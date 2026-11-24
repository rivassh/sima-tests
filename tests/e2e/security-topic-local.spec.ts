import { test, expect } from '@playwright/test';

test('Security topic on local - black box test', async ({ page }) => {
  test.setTimeout(120000);
  const baseUrl = 'http://localhost:8015';
  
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
  
  // Wait for assistant message
  const assistantMsg = page.locator('.msg.assistant').first();
  await expect(assistantMsg).toBeVisible({ timeout: 30000 });
  
  // Wait for streaming to complete
  await page.waitForFunction(() => {
    const loading = document.querySelector('.widget-summary');
    if (loading && loading.textContent?.includes('در حال بررسی')) {
      return false;
    }
    return true;
  }, { timeout: 60000 });
  
  // Get the assistant response
  const bubbles = page.locator('.msg.assistant .bubble, .msg.assistant .widget-content, .msg.assistant .widget-summary');
  const count = await bubbles.count();
  console.log('Assistant messages found:', count);
  
  for (let i = 0; i < count; i++) {
    const text = await bubbles.nth(i).innerText();
    console.log(`Assistant msg ${i}:`, text.slice(0, 500));
  }
  
  // Check page for security content
  const pageText = await page.locator('body').innerText();
  const hasSecurity = pageText.includes('امنیت') || pageText.includes('security');
  console.log('Page contains security/امنیت:', hasSecurity);
  
  // Report findings
  console.log('API calls made:', apiCalls.length);
  if (apiCalls.length > 0) {
    console.log('First call context_collection:', apiCalls[0].context_collection);
  }
});
