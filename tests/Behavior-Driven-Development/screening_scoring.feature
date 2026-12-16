Feature: Screening score validation
  As a recruiter
  I want LLM screening scores validated before persistence
  So that out-of-range or malformed scores never reach assessments

  Scenario: Valid scores are persisted as-is
    Given technical score 0.8 and cultural score 0.6
    When the assessment is sanitized
    Then overall score is derived as 0.7 when absent

  Scenario: Out-of-range scores are clamped
    Given technical score 1.4
    When the assessment is sanitized
    Then technical score is clamped to 1.0

  Scenario: String reasoning becomes a summary
    Given reasoning "strong php"
    When the assessment is sanitized
    Then reasoning is {"summary": "strong php"}
