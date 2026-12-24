<?php

declare(strict_types=1);

namespace Tests\Feature\ProcessMaker;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * ProcessMaker Modeler BPMN process models (task-wbs-060)
 *
 * Verifies that BPMN process model files exist for both req1 and req2
 * processes, are valid XML, and contain the required BPMN elements
 * as documented in docs/hr/processmaker-send-completion-link.md.
 */
class ProcessMakerModelerTest extends TestCase
{
    use RefreshDatabase;
    private function modelDir(): string
    {
        return base_path('processmaker/models');
    }
    private const PROCESSES = [
        'req2' => [
            'file' => 'req2-personnel-file-completion.bpmn',
            'elements' => [
                'startEvent' => 'start_req2',
                'userTask' => 'task_req2_employee',
                'exclusiveGateway' => 'gw_req2_hr_review',
                'userTask_review' => 'task_req2_hr_review',
                'endEvent' => 'end_req2',
            ],
        ],
        'req1' => [
            'file' => 'req1-hris-employee-info.bpmn',
            'elements' => [
                'startEvent' => 'start_req1',
                'userTask' => 'task_req1_employee',
                'userTask_review' => 'task_req1_hr_review',
                'endEvent' => 'end_req1',
            ],
        ],
    ];

    public function test_model_directory_exists(): void
    {
        $this->assertDirectoryExists($this->modelDir(), 'processmaker/models directory must exist.');
    }

    public function test_req2_model_file_exists(): void
    {
        $this->assertFileExists(
            $this->modelDir() . '/' . self::PROCESSES['req2']['file'],
            'req2 BPMN model file must exist.'
        );
    }

    public function test_req1_model_file_exists(): void
    {
        $this->assertFileExists(
            $this->modelDir() . '/' . self::PROCESSES['req1']['file'],
            'req1 BPMN model file must exist.'
        );
    }

    public function test_req2_model_is_valid_xml(): void
    {
        $this->assertValidBpmnXml(self::PROCESSES['req2']);
    }

    public function test_req1_model_is_valid_xml(): void
    {
        $this->assertValidBpmnXml(self::PROCESSES['req1']);
    }

    public function test_req2_model_contains_required_elements(): void
    {
        $this->assertBpmnContainsElements(self::PROCESSES['req2']);
    }

    public function test_req1_model_contains_required_elements(): void
    {
        $this->assertBpmnContainsElements(self::PROCESSES['req1']);
    }

    public function test_req2_model_has_correct_process_id(): void
    {
        $this->assertBpmnProcessId(self::PROCESSES['req2'], 'req2');
    }

    public function test_req1_model_has_correct_process_id(): void
    {
        $this->assertBpmnProcessId(self::PROCESSES['req1'], 'req1');
    }

    private function assertValidBpmnXml(array $process): void
    {
        $path = $this->modelDir() . '/' . $process['file'];
        $contents = (string) file_get_contents($path);
        $this->assertNotEmpty($contents, 'BPMN model file must not be empty.');
        $xml = simplexml_load_string($contents);
        $this->assertNotFalse($xml, 'BPMN model file must be valid XML.');
    }

    private function assertBpmnContainsElements(array $process): void
    {
        $path = $this->modelDir() . '/' . $process['file'];
        $contents = (string) file_get_contents($path);

        foreach ($process['elements'] as $elementType => $elementId) {
            $this->assertStringContainsString(
                sprintf('id="%s"', $elementId),
                $contents,
                sprintf('BPMN model %s is missing %s element with id "%s".', $process['file'], $elementType, $elementId)
            );
        }
    }

    private function assertBpmnProcessId(array $process, string $expectedId): void
    {
        $path = $this->modelDir() . '/' . $process['file'];
        $contents = (string) file_get_contents($path);
        $this->assertStringContainsString(
            sprintf('id="%s"', $expectedId),
            $contents,
            sprintf('BPMN model %s must define process id "%s".', $process['file'], $expectedId)
        );
    }
}
