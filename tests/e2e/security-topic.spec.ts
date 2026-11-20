import { test, expect } from '@playwright/test';

test('Security topic queries security collection', async ({ page }) => {
  const baseUrl = process.env.BASE_URL || 'https://dev2.sima.adlr.ir';
  await page.goto(`${baseUrl}/chat`);
  await page.selectOption('#topic-select', 'security');
  await page.fill('textarea[placeholder*="پیام"], textarea[placeholder*="message"], textarea[name="message"]', 'امنیت شبکه چیست؟');
  await page.click('button:has-text("ارسال"), button[type="submit"]');
  // Wait for response and check sources
  await expect(page.locator('[data-testid="sources"], .sources, .widget-summary')).toContainText('security', { timeout: 15000 });
});
