#!/usr/bin/env python3
"""Optional egress gateway: HTTP proxy that chains to a configurable upstream.

Services reach it as `http://egress:3128`; it forwards traffic either directly
(EGRESS_UPSTREAM empty) or through an upstream HTTP/SOCKS5 proxy. Upstream is
resolved by the proxy when using socks5h, so clients do not need external DNS.
"""

import base64
import os
import select
import socket
import socketserver
import struct
import sys
import time
from urllib.parse import urlsplit


def env(name: str, default: str = "") -> str:
    return os.getenv(name, default).strip()


def log(*parts) -> None:
    print(time.strftime("%Y-%m-%d %H:%M:%S"), *parts, flush=True)


LISTEN = env("EGRESS_LISTEN", "0.0.0.0:3128")
UPSTREAM = env("EGRESS_UPSTREAM")
ALLOW = [h.strip(".") for h in env("EGRESS_ALLOW").lower().split(",") if h.strip()]
TIMEOUT = float(env("EGRESS_CONNECT_TIMEOUT", "20"))

UPSTREAM_URL = None
if UPSTREAM:
    UPSTREAM_URL = urlsplit(UPSTREAM)
    if UPSTREAM_URL.scheme not in ("http", "socks5", "socks5h"):
        sys.exit(f"unsupported EGRESS_UPSTREAM scheme: {UPSTREAM_URL.scheme}")


def allowed(host: str) -> bool:
    if not ALLOW:
        return True
    host = host.lower().rstrip(".")
    return any(host == item or host.endswith("." + item) for item in ALLOW)


def split_host_port(target: str, default_port: int) -> tuple[str, int]:
    if target.startswith("["):
        host, _, rest = target[1:].partition("]")
        port = int(rest[1:]) if rest.startswith(":") else default_port
        return host, port
    host, sep, port = target.rpartition(":")
    if sep and port.isdigit():
        return host, int(port)
    return target, default_port


def recv_exact(sock: socket.socket, size: int) -> bytes:
    buf = b""
    while len(buf) < size:
        chunk = sock.recv(size - len(buf))
        if not chunk:
            raise ConnectionError("upstream closed the connection")
        buf += chunk
    return buf


def read_headers(sock: socket.socket) -> bytes:
    buf = b""
    while b"\r\n\r\n" not in buf and b"\n\n" not in buf:
        chunk = sock.recv(4096)
        if not chunk:
            break
        buf += chunk
        if len(buf) > 65536:
            raise ConnectionError("upstream header too large")
    return buf


def http_upstream(host: str, port: int) -> socket.socket:
    auth = ""
    if UPSTREAM_URL.username is not None:
        cred = f"{UPSTREAM_URL.username}:{UPSTREAM_URL.password or ''}".encode()
        auth = "Proxy-Authorization: Basic " + base64.b64encode(cred).decode() + "\r\n"
    sock = socket.create_connection(
        (UPSTREAM_URL.hostname, UPSTREAM_URL.port or 3128), TIMEOUT
    )
    sock.sendall(
        f"CONNECT {host}:{port} HTTP/1.1\r\nHost: {host}:{port}\r\n{auth}\r\n".encode("latin1")
    )
    line = read_headers(sock).split(b"\n", 1)[0].decode("latin1", "replace").strip()
    if " 200" not in line:
        sock.close()
        raise ConnectionError(f"upstream proxy refused CONNECT: {line}")
    return sock


def socks_upstream(host: str, port: int) -> socket.socket:
    sock = socket.create_connection(
        (UPSTREAM_URL.hostname, UPSTREAM_URL.port or 1080), TIMEOUT
    )
    with_auth = UPSTREAM_URL.username is not None
    methods = b"\x00\x02" if with_auth else b"\x00"
    sock.sendall(b"\x05" + bytes([len(methods)]) + methods)
    _, method = recv_exact(sock, 2)
    if method == 0xFF:
        sock.close()
        raise ConnectionError("socks: no acceptable auth method")
    if method == 0x02:
        user = (UPSTREAM_URL.username or "").encode()[:255]
        password = (UPSTREAM_URL.password or "").encode()[:255]
        sock.sendall(b"\x01" + bytes([len(user)]) + user + bytes([len(password)]) + password)
        if recv_exact(sock, 2)[1] != 0:
            sock.close()
            raise ConnectionError("socks: authentication failed")

    if UPSTREAM_URL.scheme == "socks5h":
        name = host.encode()[:255]
        address = b"\x03" + bytes([len(name)]) + name
    else:
        family, _, _, _, sockaddr = socket.getaddrinfo(
            host, port, type=socket.SOCK_STREAM
        )[0]
        address = (b"\x01" if family == socket.AF_INET else b"\x04") + socket.inet_pton(
            family, sockaddr[0]
        )

    sock.sendall(b"\x05\x01\x00" + address + struct.pack(">H", port))
    reply = recv_exact(sock, 4)
    if reply[1] != 0:
        sock.close()
        raise ConnectionError(f"socks: connect failed with code {reply[1]}")
    if reply[3] == 0x01:
        recv_exact(sock, 4)
    elif reply[3] == 0x04:
        recv_exact(sock, 16)
    elif reply[3] == 0x03:
        recv_exact(sock, recv_exact(sock, 1)[0])
    recv_exact(sock, 2)
    return sock


def connect(host: str, port: int) -> socket.socket:
    if UPSTREAM_URL is None:
        return socket.create_connection((host, port), TIMEOUT)
    if UPSTREAM_URL.scheme == "http":
        return http_upstream(host, port)
    return socks_upstream(host, port)


def forwarded_headers(headers: list[bytes]) -> list[bytes]:
    out = []
    for header in headers:
        name = header.split(b":", 1)[0].strip().lower()
        if name in (b"proxy-connection", b"proxy-authorization"):
            continue
        if name == b"connection":
            out.append(b"Connection: close\r\n")
            continue
        out.append(header)
    return out


def host_from_headers(headers: list[bytes]) -> str:
    for header in headers:
        name, _, value = header.decode("latin1").partition(":")
        if name.strip().lower() == "host":
            return split_host_port(value.strip(), 80)[0]
    return ""


class Handler(socketserver.StreamRequestHandler):
    def handle(self) -> None:
        peer = self.client_address[0]
        try:
            line = self.rfile.readline(65536).decode("latin1").strip()
            if not line:
                return
            parts = line.split()
            if len(parts) < 2:
                return self.reply(400)
            method, target = parts[0].upper(), parts[1]

            headers = []
            while True:
                header = self.rfile.readline(65536)
                if header in (b"\r\n", b"\n", b""):
                    break
                headers.append(header)

            if method == "CONNECT":
                host, port = split_host_port(target, 443)
                if not allowed(host):
                    return self.reply(403)
                remote = connect(host, port)
                self.wfile.write(b"HTTP/1.1 200 Connection Established\r\n\r\n")
                self.wfile.flush()
                log(peer, "CONNECT", f"{host}:{port}")
                self.tunnel(remote)
            else:
                parsed = urlsplit(target)
                host = parsed.hostname or host_from_headers(headers)
                if not host:
                    return self.reply(400)
                if not allowed(host):
                    return self.reply(403)
                port = parsed.port or 80
                remote = connect(host, port)
                path = parsed.path or "/"
                if parsed.query:
                    path += "?" + parsed.query
                self.wfile.write(f"{method} {path} {parts[2] if len(parts) > 2 else 'HTTP/1.1'}\r\n".encode("latin1"))
                for header in forwarded_headers(headers):
                    self.wfile.write(header)
                self.wfile.write(b"\r\n")
                self.wfile.flush()
                log(peer, method, f"http://{host}{path}")
                self.tunnel(remote)
        except Exception as exc:  # noqa: BLE001 - proxy must never crash a worker
            log(peer, "error", exc)
            try:
                self.reply(502)
            except Exception:
                pass
        finally:
            try:
                self.connection.close()
            except Exception:
                pass

    def reply(self, status: int) -> None:
        reason = {400: "Bad Request", 403: "Forbidden", 502: "Bad Gateway"}.get(status, "Error")
        body = f"{status} {reason}\n".encode()
        self.wfile.write(
            f"HTTP/1.1 {status} {reason}\r\nContent-Type: text/plain\r\nContent-Length: {len(body)}\r\n\r\n".encode()
            + body
        )
        self.wfile.flush()

    def tunnel(self, remote: socket.socket) -> None:
        try:
            while True:
                readable, _, _ = select.select([self.connection, remote], [], [], 300)
                if not readable:
                    return
                for source in readable:
                    data = source.recv(65536)
                    if not data:
                        return
                    target = remote if source is self.connection else self.connection
                    target.sendall(data)
        finally:
            remote.close()


class Server(socketserver.ThreadingTCPServer):
    allow_reuse_address = True
    daemon_threads = True


def main() -> None:
    host, port = split_host_port(LISTEN, 3128)
    log("listening on", f"{host}:{port}", "| upstream:", UPSTREAM or "direct", "| allow:", ALLOW or "any")
    with Server((host, port), Handler) as server:
        server.serve_forever()


if __name__ == "__main__":
    main()
