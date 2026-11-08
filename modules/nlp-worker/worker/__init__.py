"""SIMA NLP worker package.

Standalone, heavy NLP extraction for the SIMA offline artifact handshake.

The worker never talks to the SIMA database. It consumes a
`sima.eval.input` artifact, produces a `sima.eval.result` artifact, and both
are validated against the JSON Schemas shipped in ``schema/``.
"""

__version__ = "1.0.0"
