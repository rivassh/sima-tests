import { test, expect } from '@playwright/test';

test('Security topic on dev2 - black box test', async ({ page }) => {
  test.setTimeout(180000);
  const baseUrl = 'https://dev2.sima.adlr.ir';
  
  // Track all API calls
  const apiCalls: any[] = [];
  page.on('request', req => {
    if (req.url().includes('/api/v2/chat/completions')) {
      const postData = req.postData();
      if (postData) {
        try { apiCalls.push(JSON.parse(postData)); } catch {}
      }
    }
  });
  
  await page.goto(`${baseUrl}/chat`);
  
  // Check for login
  const loginBtn = page.locator('button:has-text("ورود"), button:has-text("Login")');
  const needsLogin = await loginBtn.isVisible({ timeout: 5000 }).catch(() => false);
  
  console.log('Needs login:', needsLogin);
  
  if (needsLogin) {
    console.log('LOGIN REQUIRED - cannot test chat without auth');
    test.skip(true, 'Requires authentication');
    return;
  }
  
  // Select Security topic
  await page.selectOption('#topic-select', 'security');
  console.log('Selected Security topic');
  
  // Send message
  await page.fill('textarea[placeholder*="پیام"], textarea[placeholder*="message"], textarea[name="message"]', 'امنیت شبکه چیست؟');
  await page.click('button:has-text("ارسال"):not(:has-text("کد"))');
  console.log('Sent message');
  
  // Wait for the assistant message to appear
  const assistantMsg = page.locator('.msg.assistant').first();
  await expect(assistantMsg).toBeVisible({ timeout: 30000 });
  
  // Wait for streaming to complete - wait for the loading indicator to disappear
  // The loading text is in widget-summary or similar
  await page.waitForFunction(() => {
    const loading = document.querySelector('.widget-summary');
    if (loading && loading.textContent?.includes('در حال بررسی')) {
      return false;
    }
    return true;
  }, { timeout: 120000 });
  
  // Now get the full assistant response
  const bubbles = page.locator('.msg.assistant .bubble');
  const count = await bubbles.count();
  console.log('Assistant bubbles found:', count);
  
  for (let i = 0; i < count; i++) {
    const text = await bubbles.nth(i).innerText();
    console.log(`Assistant bubble ${i}:`, text.slice(0, 1000));
  }
  
  // Also check widget-summary for sources
  const summaries = page.locator('.widget-summary');
  const sumCount = await summaries.count();
  console.log('Widget summaries:', sumCount);
  for (let i = 0; i < sumCount; i++) {
    const text = await summaries.nth(i).innerText();
    console.log(`Summary ${i}:`, text.slice(0, 500));
  }
  
  // Check page for "security" in sources
  const pageText = await page.locator('body').innerText();
  const hasSecurity = pageText.includes('security') || pageText.includes('امنیت');
  console.log('Page contains security/امنیت:', hasSecurity);
  
  // Report findings
  console.log('API calls made:', apiCalls.length);
  if (apiCalls.length > 0) {
    console.log('First call context_collection:', apiCalls[0].context_collection);
  }
});
