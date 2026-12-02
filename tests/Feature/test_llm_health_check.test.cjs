const assert = require('node:assert/strict');
const test = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const { execSync } = require('node:child_process');

test('task-wbs-001: LLM service configuration is properly set up', async () => {
  // Validate LLM configuration in .env
  const envFile = path.join(__dirname, '../../.env');
  const envExampleFile = path.join(__dirname, '../../.env.example');
  
  assert.ok(fs.existsSync(envFile), '.env file should exist');
  assert.ok(fs.existsSync(envExampleFile), '.env.example file should exist');
  
  const envContent = fs.readFileSync(envFile, 'utf8');
  const envExampleContent = fs.readFileSync(envExampleFile, 'utf8');
  
  // Required LLM configuration keys
  const requiredKeys = ['LLM_API_KEY', 'LLM_API_URL', 'LLM_MODEL'];
  
  for (const key of requiredKeys) {
    assert.ok(
      envExampleContent.includes(key),
      `.env.example should contain ${key} variable`
    );
    assert.ok(
      envContent.includes(key),
      `.env should contain ${key} variable`
    );
  }
  
  // Verify LLM_API_KEY is defined (placeholder ok - real key acquisition is task-wbs-002)
  const keyMatch = envContent.match(/LLM_API_KEY=([^\n\r]+)/);
  assert.ok(
    keyMatch && keyMatch[1] && keyMatch[1].length > 0,
    'LLM_API_KEY should be configured in .env'
  );
  
  console.log('LLM service configuration validation: PASSED');
});

test('task-wbs-001: LLM health check script exists and is executable', async () => {
  const scriptPath = path.join(__dirname, '../../scripts/llm_health_check.sh');
  
  assert.ok(
    fs.existsSync(scriptPath),
    'LLM health check script should exist at scripts/llm_health_check.sh'
  );
  
  const stat = fs.statSync(scriptPath);
  assert.ok(
    stat.mode & 0o111,
    'LLM health check script should be executable'
  );
  
  // Verify script content includes expected elements
  const scriptContent = fs.readFileSync(scriptPath, 'utf8');
  assert.ok(
    scriptContent.includes('LLM_API_KEY'),
    'Health check script should reference LLM_API_KEY'
  );
  assert.ok(
    scriptContent.includes('health check'),
    'Health check script should include health check logic'
  );
  
  console.log('LLM health check script validation: PASSED');
});

test('task-wbs-001: Environment variables validate LLM gateway setup', async () => {
  const envFile = path.join(__dirname, '../../.env');
  const envContent = fs.readFileSync(envFile, 'utf8');
  
  // Verify all required env vars are defined
  const requiredVars = [
    'LLM_API_KEY',
    'LLM_API_URL', 
    'LLM_MODEL',
    'LLM_HEALTH_CHECK_ENABLED'
  ];
  
  for (const varName of requiredVars) {
    const hasVar = new RegExp(`^${varName}=`, 'm').test(envContent);
    assert.ok(
      hasVar,
      `.env should define ${varName} variable for LLM service setup`
    );
  }
  
  // Verify BASE_URL is also set (used by runner and other components)
  assert.ok(
    /^BASE_URL=/m.test(envContent),
    '.env should define BASE_URL for SIMA instance'
  );
  
  console.log('LLM gateway environment validation: PASSED');
});