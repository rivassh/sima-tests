"""Canonical skill taxonomy and free-text → canonical skill mapping.

The taxonomy is versioned. Both the canonical list and the alias map live in
this module so that a score produced by the Lab worker can be reproduced on the
server side when auditing a handshake.
"""

from __future__ import annotations

import re

TAXONOMY_VERSION = "2026.10.1"

CANONICAL_SKILLS: tuple[str, ...] = (
    "PHP",
    "Laravel",
    "Python",
    "Django",
    "JavaScript",
    "TypeScript",
    "Vue.js",
    "React",
    "Node.js",
    "PostgreSQL",
    "MySQL",
    "Redis",
    "Elasticsearch",
    "Docker",
    "Kubernetes",
    "Linux",
    "Nginx",
    "AWS",
    "Terraform",
    "CI/CD",
    "Git",
    "REST API",
    "GraphQL",
    "Microservices",
    "Laravel Excel",
    "Queue",
    "Selenium",
    "Design Patterns",
    "SOLID",
    "Data Structures",
    "Machine Learning",
    "NLP",
    "Data Analysis",
    "Pandas",
    "NumPy",
    "scikit-learn",
    "Hazm",
    "Product Management",
    "Project Management",
    "Agile",
    "Scrum",
    "UI/UX",
    "Figma",
    "SEO",
    "Content Writing",
    "Sales",
    "Customer Support",
    "Accounting",
    "Human Resources",
    "Recruitment",
    "Communication",
    "Problem Solving",
    "Team Leadership",
)

# Alias → canonical skill. Keys are normalized (lowercase, no punctuation).
SKILL_ALIASES: dict[str, str] = {}


def _register_aliases() -> None:
    aliases = {
        "php": "PHP",
        "php8": "PHP",
        "php 8": "PHP",
        "php 8 3": "PHP",
        "لara vel": "Laravel",
        "لاراول": "Laravel",
        "پی اچ پی": "PHP",
        "پایتون": "Python",
        "python3": "Python",
        "جاوااسکریپت": "JavaScript",
        "جی اس": "JavaScript",
        "تایپ اسکریپت": "TypeScript",
        "ویو جی اس": "Vue.js",
        "vue": "Vue.js",
        "vuejs": "Vue.js",
        "ری اکت": "React",
        "reactjs": "React",
        "نود جی اس": "Node.js",
        "nodejs": "Node.js",
        "پی اچ پی": "PHP",
        "postgres": "PostgreSQL",
        "postgresql": "PostgreSQL",
        "پستگرس": "PostgreSQL",
        "مای اس کی ال": "MySQL",
        "mysql": "MySQL",
        "ردیس": "Redis",
        "الاستیک سرچ": "Elasticsearch",
        "elasticsearch": "Elasticsearch",
        "داکر": "Docker",
        "کوبرنتیز": "Kubernetes",
        "کوبرنتز": "Kubernetes",
        "kubernetes": "Kubernetes",
        "اوبونتو": "Linux",
        "لینوکس": "Linux",
        "انجین ایکس": "Nginx",
        "nginx": "Nginx",
        "aws": "AWS",
        "آمازون وب سرویس": "AWS",
        "تترافورم": "Terraform",
        "terraform": "Terraform",
        "ci cd": "CI/CD",
        "cicd": "CI/CD",
        "گیت": "Git",
        "git": "Git",
        "رست ای پی آی": "REST API",
        "rest": "REST API",
        "restful": "REST API",
        "rest api": "REST API",
        "گراف کی ال": "GraphQL",
        "graphql": "GraphQL",
        "میکروسرویس": "Microservices",
        "میکرو سرویس": "Microservices",
        "میکروسرویس ها": "Microservices",
        "microservices": "Microservices",
        "سیلینیوم": "Selenium",
        "selenium": "Selenium",
        "الگوهای طراحی": "Design Patterns",
        "design pattern": "Design Patterns",
        "design patterns": "Design Patterns",
        "solid": "SOLID",
        "ساختمان داده": "Data Structures",
        "یادگیری ماشین": "Machine Learning",
        "machine learning": "Machine Learning",
        "پردازش زبان طبیعی": "NLP",
        "nlp": "NLP",
        "تحلیل داده": "Data Analysis",
        "پانداس": "Pandas",
        "pandas": "Pandas",
        "نامپی": "NumPy",
        "numpy": "NumPy",
        "اسکی کیت لرن": "scikit-learn",
        "scikit learn": "scikit-learn",
        "sklearn": "scikit-learn",
        "هضم": "Hazm",
        "hazm": "Hazm",
        "مدیریت محصول": "Product Management",
        "product management": "Product Management",
        "مدیریت پروژه": "Project Management",
        "project management": "Project Management",
        "اگیل": "Agile",
        "agile": "Agile",
        "اسکرام": "Scrum",
        "scrum": "Scrum",
        "کاربردی": "UI/UX",
        "ui ux": "UI/UX",
        "user interface": "UI/UX",
        "فیگما": "Figma",
        "figma": "Figma",
        "سئو": "SEO",
        "seo": "SEO",
        "تولید محتوا": "Content Writing",
        "content writing": "Content Writing",
        "فروش": "Sales",
        "sales": "Sales",
        "پشتیبانی مشتری": "Customer Support",
        "customer support": "Customer Support",
        "حسابداری": "Accounting",
        "accounting": "Accounting",
        "منابع انسانی": "Human Resources",
        "human resources": "Human Resources",
        "hr": "Human Resources",
        "استخدام": "Recruitment",
        "recruitment": "Recruitment",
        "ارتباطات": "Communication",
        "communication": "Communication",
        "حل مسئله": "Problem Solving",
        "problem solving": "Problem Solving",
        "رهبری تیم": "Team Leadership",
        "team leadership": "Team Leadership",
        "کدنویسی": "PHP",
        "برنامه نویسی": "PHP",
        "django": "Django",
        "جنگو": "Django",
        "laravel": "Laravel",
        "لاراول": "Laravel",
    }

    for alias, canonical in aliases.items():
        SKILL_ALIASES[normalize_alias(alias)] = canonical


def normalize_alias(value: str) -> str:
    """Normalize an alias or a skill label for dictionary lookups."""
    value = value.strip().lower()
    value = value.replace("‌", " ")
    value = re.sub(r"[\s_]+", " ", value)
    value = re.sub(r"[^\w\s+#.]", "", value)
    return value.strip()


_register_aliases()

# Canonical → normalized form, so the candidate's canonical label can be
# matched against free text as well.
CANONICAL_LOOKUP: dict[str, str] = {
    normalize_alias(skill): skill for skill in CANONICAL_SKILLS
}


def canonicalize(label: str) -> str | None:
    """Map a free-text skill label onto the canonical taxonomy."""
    key = normalize_alias(label)
    if not key:
        return None

    if key in SKILL_ALIASES:
        return SKILL_ALIASES[key]

    if key in CANONICAL_LOOKUP:
        return CANONICAL_LOOKUP[key]

    return None


def extract_skills(text: str, declared: list[str] | None = None) -> list[str]:
    """Extract canonical skills from free text plus declared skill labels.

    Matching is token-aware: a multi-word skill such as ``CI/CD`` or
    ``REST API`` only matches when its tokens appear in order-adjacent form.
    """
    found: set[str] = set()

    for label in declared or []:
        canonical = canonicalize(label)
        if canonical:
            found.add(canonical)

    haystack = normalize_alias(text)
    if not haystack:
        return sorted(found)

    padded = f" {haystack} "

    for alias, canonical in SKILL_ALIASES.items():
        if not alias:
            continue
        if f" {alias} " in padded:
            found.add(canonical)

    return sorted(found)
