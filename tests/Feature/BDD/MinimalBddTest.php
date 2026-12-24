<?php
declare(strict_types=1);
namespace Tests\Feature\BDD;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
class MinimalBddTest extends TestCase {
    #[Test]
    public function trivial(): void { $this->assertTrue(true); }
}
