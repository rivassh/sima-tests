# Elasticsearch 8 with the ICU plugin required by the Persian (Hazm) analyzer
# used in the `sima_candidates` mapping (icu_normalizer token filter).
#
# The plugin zip is committed alongside this file because build containers on
# some hosts cannot reach artifacts.elastic.co. Refresh it when bumping the
# Elasticsearch version:
#   curl -fsSL -o analysis-icu-8.11.0.zip \
#     https://artifacts.elastic.co/downloads/elasticsearch-plugins/analysis-icu/analysis-icu-8.11.0.zip
#
# Build is wired into docker-compose.dev.yml under the `search` profile:
#   docker compose -f docker-compose.dev.yml --profile search up -d --build
FROM docker.elastic.co/elasticsearch/elasticsearch:8.11.0

COPY analysis-icu-8.11.0.zip /tmp/analysis-icu.zip

USER root

RUN bin/elasticsearch-plugin install --batch file:///tmp/analysis-icu.zip \
    && rm -f /tmp/analysis-icu.zip \
    && chown -R elasticsearch:elasticsearch /usr/share/elasticsearch/plugins/analysis-icu

# Elasticsearch refuses to start as root; restore the base image user.
USER elasticsearch