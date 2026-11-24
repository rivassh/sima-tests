-- Enable the pgvector extension in both the primary and the testing database.
-- Required by the sima-core profile (PostgreSQL 16 + pgvector).
CREATE EXTENSION IF NOT EXISTS vector;

\connect sima_testing

CREATE EXTENSION IF NOT EXISTS vector;
