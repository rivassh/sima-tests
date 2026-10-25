<?php
require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

$now = Carbon::now();

$candidates = [
    // ---- Engineering / Oil & Gas (HPHT focus) ----
    ["external_id"=>"JV-001","full_name"=>"مجید رفیعی","skills"=>["PHP","Laravel","PostgreSQL","Docker"],"experience_years"=>5,"source"=>"jobvision","raw_profile"=>["raw_text"=>"مجید رفیعی توسعه دهنده بکند لاراول PostgreSQL Docker، 5 سال تجربه"]],
    ["external_id"=>"JV-002","full_name"=>"علی محمدی","skills"=>["Python","Django","PostgreSQL","Redis"],"experience_years"=>3,"source"=>"jobvision","raw_profile"=>["raw_text"=>"علی محمدی توسعه دهنده پایتون جنگو PostgreSQL Redis، 3 سال تجربه"]],
    ["external_id"=>"JV-003","full_name"=>"سارا احمدی","skills"=>["Vue.js","JavaScript","CSS","REST API"],"experience_years"=>2,"source"=>"jobvision","raw_profile"=>["raw_text"=>"سارا احمدی فرانت‌اند Vue.js JavaScript، 2 سال تجربه"]],
    ["external_id"=>"JV-004","full_name"=>"رضا محمدی","skills"=>["Docker","Kubernetes","CI/CD","Linux"],"experience_years"=>4,"source"=>"jobvision","raw_profile"=>["raw_text"=>"رضا محمدی مهندس دیوops Docker Kubernetes CI/CD Linux، 4 سال تجربه"]],

    // ---- HPHT / High Pressure specialists ----
    ["external_id"=>"HPHT-001","full_name"=>"مهندس مهرداد کریمی","skills"=>["SolidWorks","CATIA","HPHT","High-Pressure Piping","FEA/Stress Analysis"],"experience_years"=>8,"source"=>"jobvision","raw_profile"=>["raw_text"=>"مهرداد کریمی مهندس مکانیک، گرایش ساخت و تبدیل انرژی. طراحی و ساخت سیستم‌های فشار بالا HPHT در صنایع نفت و گاز. تسلط بر SolidWorks و CATIA برای مدل‌سازی 3 بعدی، نقشه‌کشی و شبیه‌سازی تنش FEA. متخصص در پایپینگ فشار 500 تا 700 بار، اتصالات و شیرآلات فشار کاری. آشنا با متالورژی آلیاژهای مقاوم و آب‌بندی در شرایط دما و فشار بالا (سیل‌های پلیمری، الاستومری و فنردار). تجربه 8 ساله در طراحی، ساخت و قطعه‌سازی در صنعت نفت و گاز و رآکتورها."]],
    ["external_id"=>"HPHT-002","full_name"=>"دکتر فاطمه حسینی","skills"=>["CATIA","ANSYS","High-Pressure Systems","Metallurgy","Pipeline Design"],"experience_years"=>10,"source"=>"jobvision","raw_profile"=>["raw_text"=>"فاطمه حسینی دکتری مهندسی مکانیک، تخصص هیدرولیک فشار بالا. کارشناس سیستم‌های فشار بالا 500-700 بار در رآکتورهای صنعتی. متخصص شبیه‌سازی FEA با ANSYS و CATIA. آشنا با آب‌بندی پلیمری و الاستومری در شرایط دما و فشار بالا. تجربه 10 ساله در طراحی پایپینگ، اتصالات و شیرآلات در صنعت نفت و گاز."]],
    ["external_id"=>"HPHT-003","full_name"=>"امیر رضایی","skills"=>["SolidWorks","HPHT","CNC Machining","Quality Control","High-Pressure Piping"],"experience_years"=>6,"source"=>"jobvision","raw_profile"=>["raw_text"=>"امیر رضایی مهندس مکانیک، گرایش ساخت و تبدیل انرژی. متخصص در طراحی و ساخت سیستم‌های فشار بالا HPHT. تسلط بر SolidWorks برای مدل‌سازی و نقشه‌کشی ساخت. آشنا با ماشین‌کاری دقیق CNC، بورینگ و هونینگ. تجربه 6 ساله در کنترل کیفیت ابعادی و کارگاهی. کارکرده در پروژه‌های قطعه‌سازی و مونتاژ تجهیزات فشار بالا در صنعت نفت و گاز."]],
    ["external_id"=>"HPHT-004","full_name"=>"نگار شریفی","skills"=>["CATIA","FEA Simulation","High-Pressure Piping","Metallurgy","Elastomer Seals"],"experience_years"=>7,"source"=>"jobvision","raw_profile"=>["raw_text"=>"نگار شریفی متخصص طراحی و شبیه‌سازی سیستم‌های فشار بالا. مهارت بالا در CATIA برای مدل‌سازی 3 بعدی و نقشه‌کشی ساخت. کارشناس شبیه‌سازی تنش FEA و متالورژی آلیاژهای مقاوم. تجربه 7 ساله در آب‌بندی دما و فشار بالا با سیل‌های پلیمری و الاستومری. متخصص در اتصالات و شیرآلات فشار کاری 500 تا 700 بار."]],
    ["external_id"=>"JOB-EXP-01","full_name"=>"سینا صادقی","skills"=>["C++","Embedded Systems","IoT","Python"],"experience_years"=>4,"source"=>"jobvision","raw_profile"=>["raw_text"=>"سینا صادقی برنامه‌نویس سیستم‌های جاسازی شده و IoT. تجربه در C++ و Python برای توسعه نرم‌افزارهای همگرا. 4 سال تجربه در حوزه‌های جاسازی شده و ارتباطی."]],
    ["external_id"=>"JOB-EXP-02","full_name"=>"مریم اعظمی","skills"=>["Machine Learning","Data Science","Python","PyTorch"],"experience_years"=>3,"source"=>"jobvision","raw_profile"=>["raw_text"=>"مریم اعظمی دانشمند داده و متخصص یادگیری ماشین. مهارت در Python, PyTorch و scikit-learn برای مدل‌سازی پیش‌بینی. تجربه 3 ساله در تحلیل داده‌های بزرگ و ساخت مدل‌های خطی و غیرخطی."]],
    ["external_id"=>"JOB-EXP-03","full_name"=>"بهزاد نادری","skills"=>["React","Node.js","PostgreSQL","Docker","TypeScript"],"experience_years"=>5,"source"=>"jobvision","raw_profile"=>["raw_text"=>"بهزاد نادری توسعه‌دهنده فول‌استک با تجربه 5 ساله در React و Node.js. مهارت در PostgreSQL، Docker و TypeScript برای معماری میکروسرویس‌ها."]],
    ["external_id"=>"JOB-EXP-04","full_name"=>"لعیا موسوی","skills"=>["UI/UX Design","Figma","Vue.js","Design Systems"],"experience_years"=>4,"source"=>"jobvision","raw_profile"=>["raw_text"=>"لعیا موسوی طراح UI/UX با تجربه در Figma و Vue.js. متخصص در سیستم‌های طراحی و دسترس‌پذیری. 4 سال تجربه در طراحی رابط کاربری برای وب اپلیکیشن‌های حرفه‌ای."]],
    ["external_id"=>"JOB-EXP-05","full_name"=>"کیان راد","skills"=>["DevOps","AWS","Kubernetes","Terraform","CI/CD"],"experience_years"=>6,"source"=>"jobvision","raw_profile"=>["raw_text"=>"کیان راد مهندس DevOps با 6 سال تجربه در AWS، Kubernetes و Terraform. متخصص در خودکارسازی زیرساخت و فرآیندهای CI/CD با GitLab و GitHub Actions."]],
    ["external_id"=>"JOB-EXP-06","full_name"=>"نیلوفر کمالی","skills"=>["Laravel","REST API","MySQL","Redis","Testing"],"experience_years"=>4,"source"=>"jobvision","raw_profile"=>["raw_text"=>"نیلوفر کمالی توسعه‌دهنده لاراول با تجربه 4 ساله در آرامه REST API. مهارت در MySQL، Redis و نوشتن تست‌های واحد و یکپارچه با PHPUnit و Pest."]],
    ["external_id"=>"JOB-EXP-07","full_name"=>"پویا فرهادیان","skills"=>["Rust","Go","Distributed Systems","Blockchain"],"experience_years"=>5,"source"=>"jobvision","raw_profile"=>["raw_text"=>"پویا فرهادیان توسعه‌دهنده با تجربه در Rust و Go برای سیستم‌های توزیعی. متخصص بلاک‌چین و هم‌راسازی توزیعی. 5 سال تجربه در معماری سیستم‌های مقیاس‌پذیر."]],
    ["external_id"=>"JOB-EXP-08","full_name"=>"حسن توکلی","skills"=>["Angular","TypeScript","RxJS","GraphQL"],"experience_years"=>4,"source"=>"jobvision","raw_profile"=>["raw_text"=>"حسن توکلی توسعه‌دهنده فرانت‌اند با تجربه در Angular و TypeScript. مهارت در RxJS و GraphQL برای ساخت رابط‌های واکنش‌گرا. 4 سال تجربه در توسعه وب اپلیکیشن‌های پیچیده."]],
    ["external_id"=>"JOB-EXP-09","full_name"=>"زینب شاهرخی","skills"=>["Cybersecurity","Penetration Testing","OWASP","Security Auditing"],"experience_years"=>5,"source"=>"jobvision","raw_profile"=>["raw_text"=>"زینب شاهرخی متخصص امنیت سایبری با 5 سال تجربه در تست نفیدراهی و آسیب‌پذیری‌های OWASP. کارشناس حملات امنیتی و گواهینامه‌های امنیتی برای وب اپلیکیشن‌ها."]],
    ["external_id"=>"JOB-EXP-10","full_name"=>"محمدرضا پناهی","skills"=>["Elasticsearch","ELK Stack","Log Management","Monitoring"],"experience_years"=>3,"source"=>"jobvision","raw_profile"=>["raw_text"=>"محمدرضا پناهی متخصص حلقه لگ و مانیتورینگ با Elasticsearch و ELK Stack. تجربه 3 ساله در جمع‌آوری، تحلیل و مصاحبه لاگ‌های کاربردی برای پایش سلامت سیستم."]],
    ["external_id"=>"JOB-EXP-11","full_name"=>"مهتاب ابراهیمی","skills"=>["Flutter","Dart","Mobile Development","Firebase"],"experience_years"=>3,"source"=>"jobvision","raw_profile"=>["raw_text"=>"مهتاب ابراهیمی توسعه‌دهنده موبایل با Flutter و Dart. متخصص در Firebase برای Backend-as-a-Service. 3 سال تجربه در توسعه اپلیکیشن‌های موبایلی برای iOS و Android."]],
    ["external_id"=>"JOB-EXP-12","full_name"=>"رامین حسینی","skills"=>["PHP","Laravel","Vue.js","Livewire","SPA"],"experience_years"=>4,"source"=>"jobvision","raw_profile"=>["raw_text"=>"رامین حسینی توسعه‌دهنده لاراول و فرانت‌اند با Vue.js و Livewire. متخصص در ساخت SPAها و برنامه‌ریزی برای اپلیکیشن‌های وب تعاملی. 4 سال تجربه در توسعه دیو با الگوهای معاصر."]],
    ["external_id"=>"JOB-EXP-13","full_name"=>"فرشته قاسمی","skills"=>["Business Intelligence","Power BI","Tableau","Data Visualization"],"experience_years"=>5,"source"=>"jobvision","raw_profile"=>["raw_text"=>"فرشته قاسمی متخصص هوش تجاری با Power BI و Tableau. کارشناس در تجزیه و تحلیل داده و ساخت داشبوردهای تعاملی. 5 سال تجربه در تبدیل داده‌های خام به بینش‌های تجاری."]],
    ["external_id"=>"JOB-EXP-14","full_name"=>"ایمان شمس","skills"=>["QA Engineering","Selenium","Playwright","Test Automation"],"experience_years"=>4,"source"=>"jobvision","raw_profile"=>["raw_text"=>"ایمان شمس مهندس تست با تجربه در خودکارسازی تست با Selenium و Playwright. متخصص در استراتژی تست و یکپارچه‌سازی در CI/CD. 4 سال تجربه در توسعه فریم‌ورک‌های تست و بهینه‌سازی پوشش تست."]],
    ["external_id"=>"JOB-EXP-15","full_name"=>"سروش دهقانی","skills"=>["Redis","Kafka","Message Queues","Event-Driven Architecture"],"experience_years"=>5,"source"=>"jobvision","raw_profile"=>["raw_text"=>"سروش دهقانی مهندس با تجربه در معماری واکنش‌گرا و صف‌های پیام با Kafka و Redis. متخصص در مقmasse‌سازی رویدادها و پردازش داده‌های لحظه‌ای. 5 سال تجربه در ساخت سیستم‌های ناهمگن و اسکالابل."]],
];

foreach ($cands as $c) {
    DB::table("candidates")->insert(array_merge([
        "id"=>Str::uuid(),
        "status"=>"applied",
        "hash"=>hash("sha256",$c["external_id"]."jobvision"),
        "created_at"=>$now,
        "updated_at"=>$now
    ], $c));
}
echo "Seeded: ".DB::table("candidates")->count()." candidates\n";
