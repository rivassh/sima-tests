"""Persian-aware text normalization and tokenization.

Hazm is the heavy dependency that lives on the Lab workstation. When it is not
installed (for example in CI) the worker degrades to a deterministic built-in
normalizer instead of failing, so the handshake contract stays testable
everywhere.
"""

from __future__ import annotations

import re
import unicodedata

try:  # pragma: no cover - exercised only where Hazm is installed
    from hazm import Normalizer as _HazmNormalizer
    from hazm import Tokenizer as _HazmTokenizer

    _HAZM_AVAILABLE = True
except ImportError:  # pragma: no cover - fallback path
    _HAZM_AVAILABLE = False

ARABIC_TO_PERSIAN = {
    "ي": "ی",
    "ى": "ی",
    "ك": "ک",
    "ڪ": "ک",
    "ة": "ه",
    "ۀ": "ه",
    "أ": "ا",
    "إ": "ا",
    "آ": "ا",
    "ؤ": "و",
    "ئ": "ی",
    "ء": "",
}

DIACRITICS = re.compile(r"[ً-ْٰـ]")
NON_WORD = re.compile(r"[^\w؀-ۿ\s+#.،؛؟٪\-]+", re.UNICODE)
WHITESPACE = re.compile(r"\s+")

# Common Persian technical stopwords — kept intentionally small so that the
# offline worker stays deterministic and auditable.
STOPWORDS = frozenset(
    """
    و در به از که این را با را است برای آن یا هم تا بر می شود شد های ها
    هایی ها باشد بود خود کرد کند شده اما یا نیز باید هست هستند مورد طی
    در سال سالهای دارد داشت دارای درباره داده می تواند نیست چه کدام چون
    the a an of and or to in for with on at by is are was were be been this that
    """.split()
)

_NORMALIZER = _HazmNormalizer() if _HAZM_AVAILABLE else None
_TOKENIZER = _HazmTokenizer() if _HAZM_AVAILABLE else None


def tokenizer_name() -> str:
    """Return the identifier of the active tokenizer implementation."""
    return "hazm" if _HAZM_AVAILABLE else "builtin"


def normalize(text: str) -> str:
    """Normalize Arabic/Kaf/Persian characters and collapse whitespace."""
    if not text:
        return ""

    text = unicodedata.normalize("NFKC", text)
    text = DIACRITICS.sub("", text)

    for source, target in ARABIC_TO_PERSIAN.items():
        text = text.replace(source, target)

    if _HAZM_AVAILABLE:
        text = _NORMALIZER.normalize(text)
    else:
        text = text.replace("\u200c", " ").replace("\u200f", " ")

    return WHITESPACE.sub(" ", text).strip()


def tokenize(text: str) -> list[str]:
    """Split normalized text into comparable lowercase tokens."""
    if not text:
        return []

    normalized = normalize(text)

    if _HAZM_AVAILABLE:
        raw_tokens = _TOKENIZER.tokenize(normalized)
    else:
        raw_tokens = NON_WORD.sub(" ", normalized).split()

    tokens: list[str] = []
    for token in raw_tokens:
        token = token.strip().lower()
        if not token or token in STOPWORDS:
            continue
        tokens.append(token)

    return tokens


def token_set(text: str) -> set[str]:
    """Return the unique token set of a text."""
    return set(tokenize(text))
