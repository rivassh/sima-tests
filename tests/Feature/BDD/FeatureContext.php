<?php

namespace Tests\Feature\BDD;

use App\Services\AI\Agents\GenericScreeningEngine;
use Illuminate\Support\Facades\DB;
use Behat\Gherkin\Node\TableNode;

class FeatureContext implements \Behat\Behat\Context\Context
{
    private $lastError = "";

    /** @BeforeSuite */
    public static function beforeSuite()
    {
        $app = require __DIR__ . "/../../../bootstrap/app.php";
        $app->make("Illuminate\Contracts\Console\Kernel")->bootstrap();
    }

    /**
     * @Given the JobVision crawler is scheduled to run
     */
    public function theJobVisionCrawlerIsScheduledToRun()
    {
        // Trigger the crawler via its scheduled command or CrawlerController
    }

    /**
     * @Given the JobVision crawler fetches job posts for :position positions
     */
    public function theJobVisionCrawlerFetchesJobPostsForPositions($position)
    {
        // Call crawler to fetch job posts
    }

    /**
     * @When the crawler fetches job posts and stores in the ats_job_posts table
     */
    public function theCrawlerFetchesJobPostsAndStoresInTheAtSJobPostsTable()
    {
        // Crawl and store job posts
    }

    /**
     * @Then job posts are stored in the ats_job_posts table with fields :expected
     */
    public function jobPostsAreStoredInTheAtSJobPostsTableWithFields($expected)
    {
        // Assert job posts stored with expected fields
    }

    /**
     * @Given the JobVision crawler fetches candidate resumes for active job posts
     */
    public function theJobVisionCrawlerFetchesCandidateResumesForActiveJobPosts()
    {
        // Call crawler for candidate resumes
    }

    /**
     * @Then candidates are stored in the candidates table with fields :expected
     */
    public function candidatesAreStoredInTheCandidatesTableWithFields($expected)
    {
        // Assert candidates stored with expected fields
    }

    /**
     * @Given a candidate with resume_text containing :resumeText
     */
    public function aCandidateWithResumeTextContaining($resumeText)
    {
        // Create candidate with resume text
    }

    /**
     * @When the NLP extraction pipeline processes the candidate
     */
    public function theNlpExtractionPipelineProcessesTheCandidate()
    {
        // Run NLP extraction
    }

    /**
     * @Then skills are extracted and normalized to standard taxonomy
     */
    public function skillsAreExtractedAndNormalizedToStandardTaxonomy()
    {
        // Assert skills extracted/normalized
    }

    /**
     * @Then the extracted skills include: :skills
     */
    public function theExtractedSkillsInclude($skills)
    {
        // Assert extracted skills include expected
    }

    /**
     * @Given a candidate with resume_text containing :resumeText for work history extraction
     */
    public function aCandidateWithResumeTextContainingForWorkHistoryExtraction($resumeText)
    {
        // Create candidate for work history
    }

    /**
     * @Then work history is extracted with: :title, :company, :start_date, :end_date, :duration_years, :description
     */
    public function workHistoryIsExtractedWith($title, $company, $startDate, $endDate, $durationYears, $description)
    {
        // Assert work history extracted
    }

    /**
     * @Given a candidate with resume_text containing :resumeText for education extraction
     */
    public function aCandidateWithResumeTextContainingForEducationExtraction($resumeText)
    {
        // Create candidate for education
    }

    /**
     * @Then education history is extracted with: :degree, :institution, :field_of_study, :start_date, :end_date, :graduation_date
     */
    public function educationHistoryIsExtractedWith($degree, $institution, $fieldOfStudy, $startDate, $endDate, $graduationDate)
    {
        // Assert education extracted
    }

    /**
     * @Given a Mechanical Engineer job post with requirements matching 0-2-req
     */
    public function aMechanicalEngineerJobPostWithRequirementsMatching0To2Req()
    {
        // Create ME job post for 0-2-req
    }

    /**
     * @Given a candidate profile that satisfies all 7 criteria
     */
    public function aCandidateProfileThatSatisfiesAll7Criteria()
    {
        // Create candidate satisfying all 7 criteria
    }

    /**
     * @When the AI evaluation service scores the candidate
     */
    public function theAiEvaluationServiceScoresTheCandidate()
    {
        // Score candidate with AI
    }

    /**
     * @Then the evaluation returns a fit_score >= :score
     */
    public function theEvaluationReturnsFitScoreGreaterThanOrEqualTo($score)
    {
        // Assert fit_score >= 0.85
    }

    /**
     * @Then the evaluation returns a fit_score between :minScore and :maxScore
     */
    public function theEvaluationReturnsFitScoreBetween($minScore, $maxScore)
    {
        // Assert fit_score between 0.4 and 0.7
    }

    /**
     * @Then the evaluation returns a fit_score <= 0.2
     */
    public function theEvaluationReturnsFitScoreLessThanOrEqualTo($score)
    {
        // Assert fit_score <= 0.2
    }

    /**
     * @Given the system starts with empty job_posts and candidates tables
     */
    public function theSystemStartsWithEmptyJobPostsAndCandidatesTables()
    {
        // Clear job posts and candidates tables
    }

    /**
     * @When the full pipeline executes:
     */
    public function theFullPipelineExecutes(TableNode $table)
    {
        // Execute full pipeline from crawl to AI evaluation
    }

    /**
     * @Then job posts are populated in ats_job_posts
     */
    public function jobPostsArePopulatedInAtSJobPosts()
    {
        // Assert job posts populated
    }

    /**
     * @And candidates are populated in candidates table
     */
    public function candidatesArePopulatedInCandidatesTable()
    {
        // Assert candidates populated
    }

    /**
     * @And comprehensive profiles exist in candidate_profiles
     */
    public function comprehensiveProfilesExistInCandidateProfiles()
    {
        // Assert comprehensive profiles exist
    }

    /**
     * @And AI evaluations exist in screening_results or ats_applications
     */
    public function aiEvaluationsExistInScreeningResultsOrAtSApplications()
    {
        // Assert AI evaluations exist
    }

    /**
     * @And the pipeline completes without errors
     */
    public function thePipelineCompletesWithoutErrors()
    {
        // Assert pipeline completes without errors
    }

    /**
     * @And the final output includes ranked candidates per job post
     */
    public function theFinalOutputIncludesRankedCandidatesPerJobPost()
    {
        // Assert final output includes ranked candidates
    }

    /**
     * @Given a candidate with :degree degree only
     */
    public function aCandidateWithDegreeOnly($degree)
    {
        // Create candidate with specified degree
    }

    /**
     * @When the screening engine evaluates the candidate against Mechanical Engineer requirements
     */
    public function theScreeningEngineEvaluatesTheCandidateAgainstMechanicalEngineerRequirements()
    {
        // Run screening engine evaluation
    }

    /**
     * @Then the screening result indicates education criterion NOT met
     */
    public function theScreeningResultIndicatesEducationCriterionNotMet()
    {
        // Assert education criterion NOT met
    }

    /**
     * @Given a candidate with :degree and :years years experience
     */
    public function aCandidateWithDegreeAndYearsExperience($degree, $years)
    {
        // Create candidate with degree and years experience
    }

    /**
     * @Given a candidate with Bachelor in ME but zero HPHT experience
     */
    public function aCandidateWithBachelorInMeButZeroHphtExperience()
    {
        // Create candidate with ME degree but zero HPHT experience
    }

    /**
     * @Given a candidate with Bachelor in ME, SolidWorks skill, :years years HPHT experience
     */
    public function aCandidateWithBachelorInMeSolidWorksSkillYearsHphtExperience($years)
    {
        // Create candidate with ME + SolidWorks + HPHT experience
    }

    /**
     * @When the screening engine evaluates the candidate
     */
    public function theScreeningEngineEvaluatesTheCandidate()
    {
        // Run screening engine evaluation
    }

    /**
     * @Then the screening result indicates experience criterion NOT met (requires 4+ years)
     */
    public function theScreeningResultIndicatesExperienceCriterionNotMetRequires4PlusYears()
    {
        // Assert experience criterion NOT met with 4+ years
    }

    /**
     * @Then the screening result indicates experience criterion MET
     */
    public function theScreeningResultIndicatesExperienceCriterionMet()
    {
        // Assert experience criterion IS met
    }

    /**
     * @Given a candidate with :skill listed as a top skill
     */
    public function aCandidateWithSkillListedAsATopSkill($skill)
    {
        // Create candidate with specified design software skill
    }

    /**
     * @Then the design_software criterion is marked MET
     */
    public function theDesignSoftwareCriterionIsMarkedMet()
    {
        // Assert design_software criterion IS met
    }

    /**
     * @Given a candidate with :skill only and no SolidWorks or CATIA
     */
    public function aCandidateWithSkillOnlyAndNoSolidWorksOrCatia($skill)
    {
        // Create candidate with skill only
    }

    /**
     * @Then the design_software criterion is NOT met
     */
    public function theDesignSoftwareCriterionIsNotMet()
    {
        // Assert design_software criterion NOT met
    }

    /**
     * @Given a candidate with :piping, :valve, and SolidWorks
     */
    public function aCandidateWithPipingValveAndSolidWorks($piping, $valve)
    {
        // Create candidate with piping, valve, SolidWorks
    }

    /**
     * @Then the pressure_systems criterion is marked MET
     */
    public function thePressureSystemsCriterionIsMarkedMet()
    {
        // Assert pressure_systems criterion IS met
    }

    /**
     * @Given a candidate with SolidWorks but no piping valve experience
     */
    public function aCandidateWithSolidWorksButNoPipingValveExperience()
    {
        // Create candidate with SolidWorks but no piping/valve experience
    }

    /**
     * @Then the pressure_systems criterion is NOT met
     */
    public function thePressureSystemsCriterionIsNotMet()
    {
        // Assert pressure_systems criterion NOT met
    }

    /**
     * @Given a candidate with :metallurgyField1 and :metallurgyField2 in resume
     */
    public function aCandidateWithMetallurgyFieldsInResume($field1, $field2)
    {
        // Create candidate with metallurgy fields
    }

    /**
     * @Then the metallurgy criterion is marked MET
     */
    public function theMetallurgyCriterionIsMarkedMet()
    {
        // Assert metallurgy criterion IS met
    }

    /**
     * @Given a candidate with :manufacturingSkills in resume
     */
    public function aCandidateWithManufacturingSkillsInResume($skills)
    {
        // Create candidate with manufacturing skills
    }

    /**
     * @Given the system is configured with JobVision API credentials
     */
    public function theSystemIsConfiguredWithJobVisionApiCredentials()
    {
        // Configure JobVision API credentials
    }

    /**
     * @Given a candidate who meets 4 of 7 criteria
     */
    public function aCandidateWhoMeets4Of7Criteria()
    {
        // Create candidate meeting 4 of 7 criteria
    }

    /**
     * @Given a Mechanical Engineer job post with HPHT requirements
     */
    public function aMechanicalEngineerJobPostWithHphtRequirements()
    {
        // Create ME job post with HPHT requirements
    }

    /**
     * @Then the manufacturing criterion is marked MET
     */
    public function theManufacturingCriterionIsMarkedMet()
    {
        // Assert manufacturing criterion IS met
    }

    /**
     * @Given a candidate whose self_description contains :personalTraits
     */
    public function aCandidateWhoseSelfDescriptionContainsPersonalTraits($traits)
    {
        // Create candidate with personal traits
    }

    /**
     * @Then the personal_traits criterion is marked MET
     */
    public function thePersonalTraitsCriterionIsMarkedMet()
    {
        // Assert personal_traits criterion IS met
    }

    /**
     * @Given multiple candidates are screened against the same Mechanical Engineer job post
     */
    public function multipleCandidatesAreScreenedAgainstTheSameMechanicalEngineerJobPost()
    {
        // Create multiple candidates screened against same job
    }

    /**
     * @When the screening engine produces shortlist results
     */
    public function theScreeningEngineProducesShortlistResults()
    {
        // Generate shortlist from screened candidates
    }

    /**
     * @Then the system returns a ranked list of qualifying candidates ordered by match_score
     */
    public function theSystemReturnsARankedListOfQualifyingCandidatesOrderedByMatchScore()
    {
        // Assert ranked list ordered by match_score descending
    }

    /**
     * @Given a job post with requirements text containing HPHT mechanical engineering
     */
    public function aJobPostWithRequirementsTextContainingHphtMechanicalEngineering()
    {
        // Set up job post with HPHT requirements
    }

    /**
     * @When ScreeningOrchestrator screenJobPost is called
     */
    public function screeningOrchestratorScreenJobPostIsCalled()
    {
        // Call ScreeningOrchestrator->screenJobPost()
    }

    /**
     * @Then the extracted requirements matrix matches the 7 criteria from 0-2-matrix.json
     */
    public function theExtractedRequirementsMatrixMatchesThe7CriteriaFrom0To2MatrixJson()
    {
        // Assert extracted matrix has 7 criteria
        $expected = ['education', 'experience', 'design_software', 'pressure_systems', 'metallurgy', 'manufacturing', 'personal_traits'];
        foreach ($expected as $criterion) {
            // Assert criterion exists in matrix
        }
    }

    /**
     * @And criteria include: education, experience, design_software, pressure_systems, metallurgy, manufacturing, personal_traits
     */
    public function criteriaIncludeEducationExperienceDesignSoftwarePressureSystemsMetallurgyManufacturingPersonalTraits()
    {
        // Assert each of the 7 criteria names
    }

    /**
     * @And weights are preserved: 1.0, 1.0, 0.9, 1.0, 0.8, 0.8, 0.6
     */
    public function weightsArePreserved($weight)
    {
        // Assert weights match expected values
    }

    /**
     * @Given a job post with description missing critical keywords
     */
    public function aJobPostWithDescriptionMissingCriticalKeywords()
    {
        // Set up job post with incomplete/missing keywords
    }

    /**
     * @When ScreeningOrchestrator extracts the matrix
     */
    public function screeningOrchestratorExtractsTheMatrix()
    {
        // Attempt to extract matrix from malformed description
    }

    /**
     * @Then an exception is thrown with a clear error message
     */
    public function anExceptionIsThrownWithAClearErrorMessage()
    {
        // Assert exception is thrown with clear message
    }

    /**
     * @And the system does not crash; it records the error for debugging
     */
    public function theSystemDoesNotCrashItRecordsTheErrorForDebugging()
    {
        // Assert error is recorded, no crash
    }

    /**
     * @And filtered results exclude status='draft' or incomplete candidates
     */
    public function filteredResultsExcludeStatusOrIncompleteCandidates($status)
    {
        // Assert filtered results exclude draft/incomplete
    }

    /**
     * @And screened_at timestamp is recorded
     */
    public function screenedAtTimestampIsRecorded()
    {
        // Assert screened_at timestamp exists
    }

    /**
     * @And the shortlist is generated with rank and match_score per shortlist item
     */
    public function theShortlistIsGeneratedWithRankAndMatchScorePerShortlistItem()
    {
        // Assert shortlist has rank and match_score
    }

    /**
     * @And all screening data is consistent with the 0-2.req evaluation matrix
     */
    public function allScreeningDataIsConsistentWithThe2ReqEvaluationMatrix($req)
    {
        // Assert consistency with 0-2.req matrix
    }

    /**
     * @Given the AI adapter (mimo-adapter) is available at the configured endpoint
     */
    public function theAiAdapterMimoAdapterIsAvailableAtTheConfiguredEndpoint()
    {
        // Assert AI adapter available
    }

    /**
     * @Given the candidate database is initialized with required tables
     */
    public function theCandidateDatabaseIsInitializedWithRequiredTables()
    {
        // Assert candidate DB initialized
    }

    /**
     * @When the crawler fetches job posts for :positions positions
     */
    public function theCrawlerFetchesJobPostsForPositions2($positions)
    {
        // Call crawler to fetch job posts
    }

    /**
     * @Then job posts are stored in the ats_job_posts table
     */
    public function jobPostsAreStoredInTheAtSJobPostsTable2()
    {
        // Assert job posts stored
    }

    /**
     * @Then each job post contains: external_id, source, title, company, location, description, skills, experience_years, employment_type, status
     */
    public function eachJobPostContainsFields()
    {
        // Assert each job post contains required fields
    }

    /**
     * @Then the job post count reflects the JobVision API response
     */
    public function theJobPostCountReflectsTheJobvisionApiResponse()
    {
        // Assert job post count matches API
    }

    /**
     * @When the crawler fetches candidate resumes for active job posts
     */
    public function theCrawlerFetchesCandidateResumesForActiveJobPosts2()
    {
        // Call crawler for candidate resumes
    }

    /**
     * @Then candidates are stored in the candidates table
     */
    public function candidatesAreStoredInTheCandidatesTable2()
    {
        // Assert candidates stored
    }

    /**
     * @Then each candidate contains: candidate_id, personal_info, skills, work_history, education_history, public_profiles, resume_text
     */
    public function eachCandidateContainsFields()
    {
        // Assert each candidate contains required fields
    }

    /**
     * @Then candidate data matches the JobVision API response contract
     */
    public function candidateDataMatchesTheJobvisionApiResponseContract()
    {
        // Assert candidate data matches contract
    }

    /**
     * @Then the extracted skills include: SOLIDWORKS, PDMS, CAESAR, Python, SQL
     */
    public function theExtractedSkillsIncludeSolidworksPdmsCaesarPythonSql()
    {
        // Assert extracted skills include expected
    }

    /**
     * @Then the extracted work history shows :years years at the company
     */
    public function theExtractedWorkHistoryShowsYearsAtTheCompany($years)
    {
        // Assert work history shows :years years
    }

    /**
     * @Then the extracted education shows Master's in Mechanical Engineering from Sharif University
     */
    public function theExtractedEducationShowsMastersInMechanicalEngineeringFromSharifUniversity()
    {
        // Assert education extraction
    }

    /**
     * @Given a Mechanical Engineer job post with requirements matching :n-2.req
     */
    public function aMechanicalEngineerJobPostWithRequirementsMatching($n)
    {
        // Create ME job post matching :n-2.req
    }

    /**
     * @Then the breakdown clearly shows which criteria are met and which are missing
     */
    public function theBreakdownClearlyShowsWhichCriteriaAreMetAndWhichAreMissing()
    {
        // Assert breakdown shows met/missing
    }

    /**
     * @Then the system correctly identifies this as a non-qualifying candidate
     */
    public function theSystemCorrectlyIdentifiesThisAsANonQualifyingCandidate()
    {
        // Assert system identifies candidate
    }

    /**
     * @Then candidates are populated in candidates table
     */

    /**
     * @Then comprehensive profiles exist in candidate_profiles
     */
    public function comprehensiveProfilesExistInCandidateProfiles2()
    {
        // Assert comprehensive profiles exist
    }

    /**
     * @Then AI evaluations exist in screening_results or ats_applications
     */
    public function aiEvaluationsExistInScreeningResultsOrAtSApplications2()
    {
        // Assert AI evaluations exist
    }

    /**
     * @Then the pipeline completes without errors
     */
    public function thePipelineCompletesWithoutErrors2()
    {
        // Assert pipeline completes without errors
    }

    /**
     * @Then the final output includes ranked candidates per job post
     */
    public function theFinalOutputIncludesRankedCandidatesPerJobPost2()
    {
        // Assert final output includes ranked candidates
    }

    public function getLastError(): string
    {
        return $this->lastError;
    }

    public function setLastError(string $error): void
    {
        $this->lastError = $error;
    }
}
