# JobVision Candidate Chat Troubleshooting

## Quick checks
1. Candidate exists in DB but chatbot says none.
2. Candidate chunk missing in `document_chunks`.
3. Retrieval/threshold or routing issue.

## Diagnostic steps
1. Rebuild chat corpus:
   `docker compose exec sima-app php artisan chat:index candidates`
2. Count chunks for a name:
   `DB::table('document_chunks')->where('collection','candidates')->where('content','like','%شعبانی%')->count();`
3. Check index count:
   `DB::table('document_chunks')->where('collection','candidates')->count();`
4. Run search index (Elasticsearch, separate system):
   `docker compose exec sima-app php artisan search:index`
5. Check logs for indexing/retrieval errors.

## Common causes if still not found
1. Name not in indexed text columns (`full_name`, `skills`, `raw_profile`).
2. Candidate status filtered (archived/inactive).
3. Retrieval score below threshold or top_k too low.
4. Query routed to wrong collection.
5. Collection disabled.
6. Embeddings missing for vector search.
7. Stale cache or wrong collection_id from frontend.