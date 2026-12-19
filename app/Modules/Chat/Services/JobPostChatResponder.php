<?php

namespace App\Modules\Chat\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class JobPostChatResponder
{
    /**
     * @param array{intent:string,collection:?string,query:?string} $intent
     * @return array{matched:bool,answer?:string,meta?:array<string,mixed>}
     */
    public function respond(array $intent, array $messages): array
    {
        $intentName = $intent['intent'] ?? 'chat';
        $query = (string) ($intent['query'] ?? $this->lastUserMessage($messages));

        if ($intentName === 'start_collection' || $intentName === 'periodic_collection') {
            return ['matched' => false];
        }

        $supported = in_array($intentName, ['job_count', 'job_latest', 'job_history', 'job_changes', 'job_application_count', 'job_description', 'job_title_search', 'active_jobs'], true);
        if (! $supported) {
            return ['matched' => false];
        }

        if (! Schema::hasTable('job_posts')) {
            return ['matched' => false];
        }

        $filters = $this->extractFilters($query, $intentName);

        try {
            return match ($intentName) {
                'job_count' => $this->answerCount($filters, $query),
                'job_latest' => $this->answerLatest($filters),
                'job_history', 'job_changes' => $this->answerHistoryOrChanges($filters, $intentName),
                'job_application_count' => $this->answerApplicationCounts($filters),
                'job_description' => $this->answerDescriptions($filters),
                'job_title_search' => $this->answerTitleSearch($filters),
                'active_jobs' => $this->answerActiveJobs($filters),
                default => ['matched' => false],
            };
        } catch (\Throwable $e) {
            return ['matched' => false];
        }
    }

    /**
     * @return array{status:?string,title:?string,location:?string,company:?string,limit:int}
     */
    protected function extractFilters(string $query, string $intentName): array
    {
        $q = mb_strtolower($query, 'UTF-8');
        $status = null;
        if (preg_match('/\b(?:active|open|available|current)\b|فعال|جاری|موجود|باز/u', $q)) {
            $status = 'active';
        }
        if (preg_match('/\b(?:closed|inactive|expired)\b|بسته|غیرفعال|منقضی/u', $q)) {
            $status = 'closed';
        }
        if (preg_match('/\b(?:draft)\b|پیش.?نویس/u', $q)) {
            $status = 'draft';
        }

        $title = $this->extractTitleFilter($query);
        $location = $this->extractFieldFilter($query, [
            '/(?:در شهر|شهر|location\s*[:=]?|در)\s*[«"\']?([^\n\r,.!?؛:()]{2,40})[»"\']?/u',
        ], ['تهران', 'tehran', 'اصفهان', 'isfahan', 'شیراز', 'shiraz', 'مشهد', 'mashhad', 'تبریز', 'tabriz', 'کرج', 'karaj']);
        $company = $this->extractFieldFilter($query, [
            '/(?:شرکت|company\s*[:=]?)\s*[«"\']?([^\n\r,.!?؛:()]{2,40})[»"\']?/u',
        ], []);

        $limit = 5;
        if ($intentName === 'job_count' || $intentName === 'job_application_count') {
            $limit = 20;
        }

        return compact('status', 'title', 'location', 'company', 'limit');
    }

    protected function extractTitleFilter(string $query): ?string
    {
        $patterns = [
            '/(?:عنوان|title|برای|مربوط به|شغل|آگهی)\s*[«"\']([^»"\']{2,80})[»"\']/u',
            '/[«"\']([^»"\']{2,80})[»"\']/u',
            '/(?:for|about|titled?)\s+([a-zA-Z0-9\-\/\s]{3,60})(?:\?|$|\.)/iu',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $query, $m)) {
                $value = trim($m[1]);
                if ($value !== '' && ! preg_match('/^(active|closed|draft|job|jobs|شغل|آگهی)$/iu', $value)) {
                    return mb_substr($value, 0, 80);
                }
            }
        }
        return null;
    }

    /**
     * @param array<int,string> $patterns
     * @param array<int,string> $knownValues
     */
    protected function extractFieldFilter(string $query, array $patterns, array $knownValues): ?string
    {
        $lower = mb_strtolower($query, 'UTF-8');
        foreach ($knownValues as $value) {
            if ($value !== '' && mb_strpos($lower, mb_strtolower($value, 'UTF-8')) !== false) {
                return $value;
            }
        }
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $query, $m)) {
                $value = trim($m[1]);
                if ($value !== '') {
                    return mb_substr($value, 0, 40);
                }
            }
        }
        return null;
    }

    protected function baseQuery(array $filters)
    {
        $query = DB::table('job_posts');
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        $this->applyLikeFilter($query, $filters['title'] ?? null, ['title']);
        $this->applyLikeFilter($query, $filters['location'] ?? null, ['location']);
        $this->applyLikeFilter($query, $filters['company'] ?? null, ['company']);
        return $query;
    }

    protected function applyLikeFilter($query, ?string $value, array $columns): void
    {
        $value = trim((string) $value);
        if ($value === '') {
            return;
        }
        $needle = '%'.mb_strtolower($value, 'UTF-8').'%';
        $query->where(function ($q) use ($columns, $needle) {
            foreach ($columns as $column) {
                $q->orWhereRaw("LOWER(CAST({$column} AS TEXT)) LIKE ?", [$needle]);
            }
        });
    }

    protected function answerCount(array $filters, string $rawQuery): array
    {
        $base = $this->baseQuery($filters);
        $filtered = (clone $base)->count();
        $total = DB::table('job_posts')->count();
        $active = DB::table('job_posts')->where('status', 'active')->count();
        $closed = DB::table('job_posts')->where('status', 'closed')->count();
        $draft = DB::table('job_posts')->where('status', 'draft')->count();

        $lines = [];
        $lines[] = '## وضعیت آگهی‌های شغلی (بر اساس داده‌های ذخیره‌شده)';
        $lines[] = '- تعداد کل آگهی‌ها: '.$total;
        $lines[] = '- فعال: '.$active.' | بسته: '.$closed.' | پیش‌نویس: '.$draft;
        if ($this->hasFilter($filters)) {
            $lines[] = '- نتیجه با فیلترهای درخواستی: '.$filtered;
            $lines[] = '- فیلترها: '.$this->describeFilters($filters);
        }
        $lines[] = '';
        $lines[] = '_منبع پاسخ: جدول `job_posts` در پایگاه داده محلی. این اعداد وضعیت ذخیره‌شده را نشان می‌دهند و ممکن است با منبع خارجی هم‌زمان نباشند._';

        return ['matched' => true, 'answer' => implode("\n", $lines), 'meta' => ['intent' => 'job_count', 'filtered_count' => $filtered, 'total' => $total]];
    }

    protected function answerLatest(array $filters): array
    {
        $rows = $this->baseQuery($filters)
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->limit(max(1, (int) ($filters['limit'] ?? 5)))
            ->get(['id', 'title', 'company', 'location', 'status', 'published_at', 'updated_at', 'created_at', 'application_count']);

        $lines = ['## آخرین وضعیت آگهی‌های شغلی'];
        if ($this->hasFilter($filters)) {
            $lines[] = '- فیلترها: '.$this->describeFilters($filters);
        }
        if ($rows->isEmpty()) {
            $lines[] = '';
            $lines[] = 'آگهی مطابق با این درخواست در داده‌های ذخیره‌شده پیدا نشد.';
        } else {
            foreach ($rows as $i => $row) {
                $title = trim((string) ($row->title ?? '')) ?: 'بدون عنوان';
                $status = $this->statusLabel((string) ($row->status ?? ''));
                $company = trim((string) ($row->company ?? ''));
                $location = trim((string) ($row->location ?? ''));
                $when = $row->updated_at ?? $row->published_at ?? $row->created_at ?? null;
                $apps = $this->hasColumn('application_count') ? (int) ($row->application_count ?? 0) : null;
                $parts = ["**{$title}** ({$status})"];
                if ($company !== '') $parts[] = "شرکت: {$company}";
                if ($location !== '') $parts[] = "مکان: {$location}";
                if ($apps !== null) $parts[] = "تعداد متقاضی/درخواست ثبت‌شده: {$apps}";
                if (! empty($when)) $parts[] = "آخرین به‌روزرسانی: {$when}";
                $lines[] = ($i + 1).'. '.implode(' — ', $parts);
            }
        }
        $lines[] = '';
        $lines[] = '_منبع پاسخ: داده‌های ذخیره‌شده `job_posts` (آخرین وضعیت موجود محلی)._';

        return ['matched' => true, 'answer' => implode("\n", $lines), 'meta' => ['intent' => 'job_latest', 'count' => $rows->count()]];
    }

    protected function answerActiveJobs(array $filters): array
    {
        $filters['status'] = $filters['status'] ?? 'active';
        $rows = $this->baseQuery($filters)
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->limit(max(1, (int) ($filters['limit'] ?? 5)))
            ->get(['id', 'title', 'company', 'location', 'status', 'published_at', 'updated_at', 'application_count']);

        $count = $this->baseQuery($filters)->count();
        $lines = ['## آگهی‌های شغلی'];
        $lines[] = '- تعداد نتایج مطابق: '.$count;
        if ($this->hasFilter($filters)) {
            $lines[] = '- فیلترها: '.$this->describeFilters($filters);
        }
        $lines[] = '';
        if ($rows->isEmpty()) {
            $lines[] = 'آگهی مطابقی در داده‌های ذخیره‌شده یافت نشد.';
        } else {
            foreach ($rows as $i => $row) {
                $title = trim((string) ($row->title ?? '')) ?: 'بدون عنوان';
                $status = $this->statusLabel((string) ($row->status ?? ''));
                $company = trim((string) ($row->company ?? ''));
                $location = trim((string) ($row->location ?? ''));
                $apps = $this->hasColumn('application_count') ? (int) ($row->application_count ?? 0) : null;
                $meta = array_filter([
                    $company !== '' ? "شرکت: {$company}" : null,
                    $location !== '' ? "مکان: {$location}" : null,
                    $apps !== null ? "متقاضی/درخواست: {$apps}" : null,
                ]);
                $lines[] = ($i + 1).'. **'.$title.'** — '.$status.( $meta ? ' ('.implode('، ', $meta).')' : '');
            }
            if ($count > $rows->count()) {
                $lines[] = '';
                $lines[] = '_نمایش '.$rows->count().' مورد از '.$count.' نتیجه._';
            }
        }
        $lines[] = '';
        $lines[] = '_منبع پاسخ: داده‌های ذخیره‌شده `job_posts`._';
        return ['matched' => true, 'answer' => implode("\n", $lines), 'meta' => ['intent' => 'active_jobs', 'count' => $count]];
    }

    protected function answerDescriptions(array $filters): array
    {
        $rows = $this->baseQuery($filters)
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->limit(max(1, (int) ($filters['limit'] ?? 5)))
            ->get(['id', 'title', 'company', 'location', 'status', 'description', 'skills', 'experience_years', 'employment_type', 'updated_at']);

        $lines = ['## توضیحات آگهی‌های شغلی'];
        if ($this->hasFilter($filters)) {
            $lines[] = '- فیلترها: '.$this->describeFilters($filters);
        }
        if ($rows->isEmpty()) {
            $lines[] = '';
            $lines[] = 'آگهی مطابقی برای نمایش توضیحات در داده‌های ذخیره‌شده پیدا نشد.';
        } else {
            foreach ($rows as $i => $row) {
                $title = trim((string) ($row->title ?? '')) ?: 'بدون عنوان';
                $status = $this->statusLabel((string) ($row->status ?? ''));
                $desc = trim((string) ($row->description ?? ''));
                $skills = $this->decodeList($row->skills ?? null);
                $lines[] = '';
                $lines[] = '### '.($i + 1).'. '.$title.' ('.$status.')';
                $meta = array_filter([
                    trim((string) ($row->company ?? '')) !== '' ? 'شرکت: '.$row->company : null,
                    trim((string) ($row->location ?? '')) !== '' ? 'مکان: '.$row->location : null,
                    ! empty($row->employment_type) ? 'نوع همکاری: '.$row->employment_type : null,
                    ! empty($row->experience_years) ? 'سابقه: '.$row->experience_years.' سال' : null,
                ]);
                if ($meta) $lines[] = '- '.implode(' | ', $meta);
                if ($skills !== []) $lines[] = '- مهارت‌ها: '.implode('، ', array_slice($skills, 0, 12));
                if ($desc !== '') {
                    $desc = preg_replace('/\s+/u', ' ', $desc) ?? $desc;
                    if (mb_strlen($desc, 'UTF-8') > 800) $desc = mb_substr($desc, 0, 800, 'UTF-8').'…';
                    $lines[] = '- توضیحات: '.$desc;
                } else {
                    $lines[] = '- توضیحات: در داده‌های ذخیره‌شده ثبت نشده است.';
                }
            }
        }
        $lines[] = '';
        $lines[] = '_منبع پاسخ: فیلدهای عنوان/توضیحات/مهارت‌ها در `job_posts`._';
        return ['matched' => true, 'answer' => implode("\n", $lines), 'meta' => ['intent' => 'job_description', 'count' => $rows->count()]];
    }

    protected function answerTitleSearch(array $filters): array
    {
        $rows = $this->baseQuery($filters)
            ->orderByDesc('updated_at')
            ->limit(max(1, (int) ($filters['limit'] ?? 10)))
            ->get(['id', 'title', 'company', 'location', 'status', 'employment_type', 'application_count', 'updated_at']);

        $lines = ['## جست‌وجوی عنوان شغل'];
        if ($this->hasFilter($filters)) {
            $lines[] = '- فیلترها: '.$this->describeFilters($filters);
        }
        $count = $this->baseQuery($filters)->count();
        $lines[] = '- تعداد نتایج: '.$count;
        $lines[] = '';
        if ($rows->isEmpty()) {
            $lines[] = 'عنوان/فیلتر درخواستی در آگهی‌های ذخیره‌شده پیدا نشد.';
        } else {
            foreach ($rows as $i => $row) {
                $title = trim((string) ($row->title ?? '')) ?: 'بدون عنوان';
                $parts = [$this->statusLabel((string) ($row->status ?? ''))];
                if (trim((string) ($row->company ?? '')) !== '') $parts[] = 'شرکت: '.$row->company;
                if (trim((string) ($row->location ?? '')) !== '') $parts[] = 'مکان: '.$row->location;
                if (! empty($row->employment_type)) $parts[] = 'نوع: '.$row->employment_type;
                if ($this->hasColumn('application_count')) $parts[] = 'متقاضی: '.(int) ($row->application_count ?? 0);
                $lines[] = ($i + 1).'. **'.$title.'** — '.implode('، ', $parts);
            }
        }
        $lines[] = '';
        $lines[] = '_منبع پاسخ: جست‌وجوی متنی روی فیلدهای ذخیره‌شده آگهی (`job_posts`)._';
        return ['matched' => true, 'answer' => implode("\n", $lines), 'meta' => ['intent' => 'job_title_search', 'count' => $count]];
    }

    protected function answerApplicationCounts(array $filters): array
    {
        if (! $this->hasColumn('application_count')) {
            return ['matched' => true, 'answer' => "فیلد تعداد متقاضی/درخواست (`application_count`) در طرح داده ذخیره‌شده موجود نیست.", 'meta' => ['intent' => 'job_application_count']];
        }
        $rows = $this->baseQuery($filters)
            ->orderByDesc('application_count')
            ->orderByDesc('updated_at')
            ->limit(max(1, (int) ($filters['limit'] ?? 10)))
            ->get(['id', 'title', 'company', 'location', 'status', 'application_count', 'updated_at']);
        $sum = (int) $this->baseQuery($filters)->sum('application_count');
        $count = $this->baseQuery($filters)->count();

        $lines = ['## تعداد متقاضی/درخواست آگهی‌ها'];
        if ($this->hasFilter($filters)) $lines[] = '- فیلترها: '.$this->describeFilters($filters);
        $lines[] = '- تعداد آگهی‌های مطابق: '.$count;
        $lines[] = '- مجموع تعداد متقاضی/درخواست ثبت‌شده (در نتایج مطابق): '.$sum;
        $lines[] = '';
        if ($rows->isEmpty()) {
            $lines[] = 'آگهی مطابقی پیدا نشد.';
        } else {
            foreach ($rows as $i => $row) {
                $title = trim((string) ($row->title ?? '')) ?: 'بدون عنوان';
                $lines[] = ($i + 1).'. **'.$title.'** — '.$this->statusLabel((string) ($row->status ?? '')).' — متقاضی/درخواست: '.(int) ($row->application_count ?? 0);
            }
        }
        $lines[] = '';
        $lines[] = '_منبع پاسخ: فیلد `application_count` در `job_posts` (داده ذخیره‌شده محلی)._';
        return ['matched' => true, 'answer' => implode("\n", $lines), 'meta' => ['intent' => 'job_application_count', 'count' => $count, 'sum' => $sum]];
    }

    protected function answerHistoryOrChanges(array $filters, string $intentName): array
    {
        $hasHistoryTable = Schema::hasTable('job_post_histories') || Schema::hasTable('job_post_history') || Schema::hasTable('ats_job_post_histories');
        $rows = $this->baseQuery($filters)
            ->orderByDesc('updated_at')
            ->limit(max(1, (int) ($filters['limit'] ?? 5)))
            ->get(['id', 'title', 'status', 'created_at', 'updated_at', 'published_at', 'content_hash']);

        $lines = [$intentName === 'job_changes' ? '## تغییرات آگهی‌های شغلی' : '## تاریخچه آگهی‌های شغلی'];
        if ($this->hasFilter($filters)) $lines[] = '- فیلترها: '.$this->describeFilters($filters);
        $lines[] = '';

        if ($hasHistoryTable) {
            $lines[] = 'جدول تاریخچه در طرح داده وجود دارد، اما پاسخ قطعی در این مسیر پیاده‌سازی نشده است.';
        } elseif ($rows->isEmpty()) {
            $lines[] = 'آگهی مطابقی برای بررسی تاریخچه/تغییرات در داده‌های ذخیره‌شده پیدا نشد.';
        } else {
            $lines[] = 'جدول تاریخچه/لاگ تغییرات مجزا برای آگهی‌ها در طرح داده ذخیره‌شده موجود نیست؛ بنابراین فقط آخرین وضعیت ثبت‌شده و برچسب‌های زمانی قابل گزارش است:';
            foreach ($rows as $i => $row) {
                $title = trim((string) ($row->title ?? '')) ?: 'بدون عنوان';
                $hash = $this->hasColumn('content_hash') ? trim((string) ($row->content_hash ?? '')) : '';
                $parts = [
                    $this->statusLabel((string) ($row->status ?? '')),
                    'ایجاد: '.($row->created_at ?? 'نامشخص'),
                    'آخرین به‌روزرسانی: '.($row->updated_at ?? 'نامشخص'),
                ];
                if (! empty($row->published_at)) $parts[] = 'انتشار: '.$row->published_at;
                if ($hash !== '') $parts[] = 'اثر محتوا: '.substr($hash, 0, 12);
                $lines[] = ($i + 1).'. **'.$title.'** — '.implode('، ', $parts);
            }
        }

        $lines[] = '';
        $lines[] = '_منبع پاسخ: بر اساس ستون‌های زمانی/وضعیت موجود در `job_posts`; تاریخچه تغییرات ردیفی جداگانه پشتیبانی نمی‌شود مگر اینکه طرح داده آن را فراهم کند._';
        return ['matched' => true, 'answer' => implode("\n", $lines), 'meta' => ['intent' => $intentName, 'count' => $rows->count(), 'history_table' => $hasHistoryTable]];
    }

    protected function hasFilter(array $filters): bool
    {
        return ! empty($filters['status']) || ! empty($filters['title']) || ! empty($filters['location']) || ! empty($filters['company']);
    }

    protected function describeFilters(array $filters): string
    {
        $parts = [];
        if (! empty($filters['status'])) $parts[] = 'وضعیت='.$this->statusLabel((string) $filters['status']);
        if (! empty($filters['title'])) $parts[] = 'عنوان~'.(string) $filters['title'];
        if (! empty($filters['location'])) $parts[] = 'مکان~'.(string) $filters['location'];
        if (! empty($filters['company'])) $parts[] = 'شرکت~'.(string) $filters['company'];
        return $parts === [] ? 'بدون فیلتر' : implode('، ', $parts);
    }

    protected function statusLabel(string $status): string
    {
        return match ($status) {
            'active' => 'فعال',
            'closed' => 'بسته',
            'draft' => 'پیش‌نویس',
            default => $status !== '' ? $status : 'نامشخص',
        };
    }

    /**
     * @return array<int,string>
     */
    protected function decodeList($value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map(fn ($v) => trim((string) $v), $value), fn ($v) => $v !== ''));
        }
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return array_values(array_filter(array_map(fn ($v) => trim((string) $v), $decoded), fn ($v) => $v !== ''));
            }
        }
        return [];
    }

    protected function hasColumn(string $column): bool
    {
        try {
            return Schema::hasColumn('job_posts', $column);
        } catch (\Throwable $e) {
            return false;
        }
    }

    protected function lastUserMessage(array $messages): string
    {
        $users = array_values(array_filter($messages, fn ($m) => ($m['role'] ?? '') === 'user'));
        if ($users === []) return '';
        $last = end($users);
        return (string) ($last['content'] ?? '');
    }
}
