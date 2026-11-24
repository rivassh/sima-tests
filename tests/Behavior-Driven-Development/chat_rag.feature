Feature: RAG Faithfulness and Context
  As a QA engineer
  I want to verify RAG grounding and context handling
  So that answers are based on retrieved documents

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And the chat API base URL is configured

  Scenario: RAG retrieves relevant chunks from collection
    Given the jobvision-chat collection contains relevant documents
    When I send a RAG query about active jobs
    Then the response should be grounded in retrieved chunks
    And the answer should reference actual job data

  Scenario: RAG with low confidence chunks discards context
    Given retrieved chunks have distance above the faithfulness threshold (0.75)
    When a RAG query is executed
    Then those chunks should be discarded
    And no context should be injected into the system prompt

  Scenario: RAG context limited to max_context_chars
    Given retrieved context exceeds 4000 characters
    When a RAG query is executed
    Then the context should be truncated to max_context_chars (4000)

  Scenario: RAG answer does not hallucinate when no context found
    Given a query with no matching documents in the collection
    When a RAG query is executed
    Then the assistant should indicate no relevant information was found
    And should not fabricate job data
