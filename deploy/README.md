# استقرار SIMA با Ansible

این playbook فایل‌های پروژه را با SSH به سرور می‌فرستد و پروفایل `sima-core`
را با Docker Compose اجرا می‌کند. سرویس‌ها فقط به شبکه‌ی خارجی Docker متصل
می‌شوند؛ پورت میزبان برای برنامه، nginx یا phpMyAdmin منتشر نمی‌شود.

## پیش‌نیازها

- روی کنترلر: Ansible، مجموعه‌ی `ansible.posix` و `rsync`
- روی سرور: SSH، Docker Compose v2.24 یا جدیدتر، `rsync` و دسترسی کاربر SSH به Docker
- شبکه‌ی خارجی Docker (به‌طور پیش‌فرض `sail`) از قبل روی سرور ساخته شده باشد.
- فایل runtime پروژه و کلیدهای mimo روی سرور تنظیم شده باشند:
  - `<SIMA_PROJECT_PATH>/.env`
  - `<SIMA_PROJECT_PATH>/services/modular-mimo-adapter/api-keys.txt`

این فایل‌های حاوی تنظیمات/اطلاعات حساس از کنترلر کپی نمی‌شوند و playbook آن‌ها
را بازنویسی نمی‌کند. اگر این اولین استقرار است، ابتدا آن‌ها را روی سرور با
مقادیر امن ایجاد کنید.

## اجرا

از ریشه‌ی پروژه:

```sh
cp deploy/.env.example deploy/.env
# مقدارهای deploy/.env را ویرایش کنید.
ansible-galaxy collection install -r deploy/requirements.yml
./deploy/deploy.sh
```

`SIMA_HOST` می‌تواند IP یا نام DNS باشد؛ مقدار پیش‌فرضی در inventory ثبت نشده
است. کلید SSH را با `SIMA_SSH_KEY` تعیین کنید یا آن را خالی بگذارید تا SSH از
تنظیمات عادی کاربر استفاده کند. در صورت استفاده از رمز عبور، از سازوکار امن
Ansible مانند `./deploy/deploy.sh --ask-pass` استفاده کنید؛ رمز را در `.env`
قرار ندهید.

مسیر نصب و نام شبکه به‌ترتیب با `SIMA_PROJECT_PATH` و
`SIMA_DOCKER_NETWORK` در `deploy/.env` قابل تغییر هستند. فایل `deploy/.env`
فقط روی کنترلر می‌ماند و به سرور منتقل نمی‌شود.

## نکات عملیاتی

- برای جلوگیری از حذف داده‌ها، همگام‌سازی فایل‌ها با گزینه‌ی حذف فایل‌های مقصد
  اجرا نمی‌شود.
- playbook مهاجرت دیتابیس را خودکار اجرا نمی‌کند. پس از بررسی backup و تغییرات
  دیتابیس، در صورت نیاز مهاجرت را آگاهانه اجرا کنید.
- Compose پروژه را با `--profile sima-core` بالا می‌آورد. سرویس‌ها روی شبکه‌ی
  خارجی موردنظر قابل دسترسی‌اند، اما روی IP یا پورت میزبان bind نمی‌شوند.
- پس از استقرار، وضعیت را روی سرور با
  `docker compose -f docker-compose.yml -f deploy/docker-compose.deploy.yml --profile sima-core ps`
  بررسی کنید.
