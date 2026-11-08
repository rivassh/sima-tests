<?php

declare(strict_types=1);

namespace App\Services\AI\Extraction;

use App\Services\Talent\Contracts\CandidateSourceInterface;

class NLPExtractionPipeline
{
    protected array $extractors = [];

    public function __construct()
    {
        // Register extractors
        $this->extractors = [
            'skills' => new SkillExtractor(),
            'work_history' => new WorkHistoryExtractor(),
            'education' => new EducationExtractor(),
        ];
    }

    public function extractAll(string $resumeText): array
    {
        $results = [];

        foreach ($this->extractors as $type => $extractor) {
            $results[$type] = $extractor->extract($resumeText);
        }

        return $results;
    }

    public function extract(string $type, string $resumeText): array
    {
        if (!isset($this->extractors[$type])) {
            throw new \InvalidArgumentException("Unknown extraction type: {$type}");
        }

        return $this->extractors[$type]->extract($resumeText);
    }
}

class SkillExtractor
{
    protected array $skillKeywords = [
        'SolidWorks' => ['solidworks', 'سولیدویرکس', 'solid works'],
        'CATIA' => ['catia', 'کاتیای'],
        'CNC' => ['cnc', 'ماژیک', 'cnc machining'],
        'Boring' => ['boring', 'بورینگ'],
        'Honing' => ['honing', 'هونینگ'],
        'CNC Milling' => ['cnc milling', 'فریز کردن', 'فریزکاری'],
        'CNC Turning' => ['cnc turning', 'تراشکاری'],
        'AutoCAD' => ['autocad', 'اوتوکد'],
        'PDMS' => ['pdms'],
        'CAESAR' => ['caesar', 'سیزار'],
        'Python' => ['python', 'پایتون'],
        'SQL' => ['sql', 'سی‌کیوال'],
        'Piping' => ['piping', 'پایپینگ', 'لوله‌کشی'],
        'Valves' => ['valves', 'شیرآلات', 'شیر'],
        'Metallurgy' => ['metallurgy', 'متالورژی', 'آلیاژ'],
        'Sealing' => ['sealing', 'آب‌بندی', 'سیل', 'seal'],
        'High Pressure' => ['high pressure', 'فشار بالا', 'hpht'],
        'Hydraulics' => ['hydraulics', 'هیدرولیک'],
        'Oil & Gas' => ['oil and gas', 'نفت و گاز', 'oil & gas'],
        'Reactors' => ['reactor', 'reactors', 'راکتور'],
        'Quality Control' => ['quality control', 'کنترل کیفیت', 'qc', 'qa'],
        'Dimensional QC' => ['dimensional qc', 'کیفیت ابعادی', 'dimensional quality'],
        'Field Assembly' => ['field assembly', 'مونتاز', 'montaj'],
        'Field Testing' => ['field testing', 'تست میدانی', 'test'],
        'Mechanical Engineering' => ['mechanical engineering', 'مهندسی مکانیک'],
        'Design' => ['design', 'طراحی', 'designing'],
        'Manufacturing' => ['manufacturing', 'تولید', 'ساخت'],
        'Fabrication' => ['fabrication', 'فابریکیشن'],
        'Project Management' => ['project management', 'مدیریت پروژه'],
    ];

    public function extract(string $resumeText): array
    {
        $text = mb_strtolower($resumeText);
        $foundSkills = [];

        foreach ($this->skillKeywords as $canonical => $variants) {
            foreach ($variants as $variant) {
                if (stripos($text, $variant) !== false) {
                    $foundSkills[] = $canonical;
                    break;
                }
            }
        }

        return array_values(array_unique($foundSkills));
    }
}

class WorkHistoryExtractor
{
    public function extract(string $resumeText): array
    {
        $results = [];

        // Patterns to extract work experience
        $patterns = [
            // "Senior HPHT Piping Engineer at Company 6 years"
            '/(?:Senior|Junior|Lead|Principal)?\s*([A-Za-z\s]+(?:Engineer|Manager|Specialist|Analyst|Technician))\s+(?:at|@)\s+([A-Za-z0-9\s&.,-]+)\s+(\d+)\s*years?/i',
            // "6 years as Mechanical Engineer at Company"
            '/(\d+)\s*years?\s+(?:as|working as|experience as)\s+([A-Za-z\s]+(?:Engineer|Manager|Specialist|Analyst|Technician))\s+(?:at|@)\s+([A-Za-z0-9\s&.,-]+)/i',
            // Persian patterns
            '/(\d+)\s*سال\s+(?:تجربه|سابقه)\s+(?:به عنوان|در سمت)\s+([^،]+)\s+(?:در|شرکت)\s+([^،]+)/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $resumeText, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    if (count($match) >= 4) {
                        $results[] = [
                            'title' => trim($match[1]),
                            'company' => trim($match[2]),
                            'duration_years' => (int) $match[3],
                            'description' => '',
                        ];
                    }
                }
            }
        }

        // If no pattern matches, try to extract from structured text
        if (empty($results)) {
            $results = $this->extractFromStructured($resumeText);
        }

        return $results;
    }

    protected function extractFromStructured(string $text): array
    {
        $results = [];
        $lines = explode("\n", $text);

        foreach ($lines as $line) {
            // Look for patterns like "2018-2022: Senior Engineer at Company"
            if (preg_match('/(\d{4})\s*-\s*(\d{4}|present)\s*[:\-]\s*(.+)/i', $line, $match)) {
                $start = (int) $match[1];
                $end = $match[2] === 'present' ? (int) date('Y') : (int) $match[2];
                $duration = $end - $start;
                $description = trim($match[3]);

                // Try to extract title and company
                if (preg_match('/(.+?)\s+(?:at|@)\s+(.+)/i', $description, $m)) {
                    $results[] = [
                        'title' => trim($m[1]),
                        'company' => trim($m[2]),
                        'start_date' => (string) $start,
                        'end_date' => (string) $end,
                        'duration_years' => $duration,
                        'description' => $description,
                    ];
                }
            }
        }

        return $results;
    }
}

class EducationExtractor
{
    protected array $degreeKeywords = [
        'PhD' => ['phd', 'ph.d', 'دکترا', 'doctorate'],
        'Master' => ['master', 'msc', 'm.sc', 'm.s.', 'ماستر', 'کارشناسی ارشد', 'ms', 'm.s'],
        'Bachelor' => ['bachelor', 'bsc', 'b.sc', 'b.s.', 'lisans', 'لیسانس', 'کارشناسی', 'bs', 'b.s'],
        'Associate' => ['associate', 'associates', 'کاردانی', 'associate degree'],
        'Diploma' => ['diploma', 'دیپلم', 'high school'],
    ];

    protected array $fieldKeywords = [
        'Mechanical Engineering' => ['mechanical engineering', 'مهندسی مکانیک', 'mechanical'],
        'Electrical Engineering' => ['electrical engineering', 'مهندسی برق', 'electrical'],
        'Civil Engineering' => ['civil engineering', 'مهندسی عمران', 'civil'],
        'Computer Science' => ['computer science', 'computer engineering', 'computer', 'علوم کامپیوتر', 'مهندسی کامپیوتر'],
        'Chemical Engineering' => ['chemical engineering', 'مهندسی شیمی'],
        'Industrial Engineering' => ['industrial engineering', 'مهندسی صنایع'],
        'Materials Science' => ['materials', 'ماتریال', 'material science', 'fluent materials'],
        'Physics' => ['physics', 'فیزیک'],
        'Mathematics' => ['mathematics', 'math', 'ریاضی'],
    ];

    public function extract(string $resumeText): array
    {
        $text = mb_strtolower($resumeText);
        $results = [];

        foreach ($this->degreeKeywords as $degree => $variants) {
            foreach ($variants as $variant) {
                if (stripos($text, $variant) !== false) {
                    // Try to extract field of study near this degree
                    $field = $this->extractField($text, $variant);

                    $results[] = [
                        'degree' => $degree,
                        'field_of_study' => $field,
                        'institution' => $this->extractInstitution($text),
                        'graduation_date' => $this->extractGraduationDate($text),
                    ];
                    break;
                }
            }
        }

        return array_values($results);
    }

    protected function extractField(string $text, string $degreeVariant): string
    {
        foreach ($this->fieldKeywords as $field => $variants) {
            foreach ($variants as $variant) {
                if (stripos($text, $variant) !== false) {
                    return $field;
                }
            }
        }
        return '';
    }

    protected function extractInstitution(string $text): string
    {
        $institutions = [
            'Sharif University' => ['sharif', 'شریف', 'sharif university'],
            'Tehran University' => ['tehran university', 'دانشگاه تهران', 'university of tehran'],
            'Amirkabir University' => ['amirkabir', 'امیرکبیر', 'aut'],
            'Iran University' => ['iran university', 'دانشگاه علم و صنعت', 'elmo sanat'],
            'Polytechnic' => ['polytechnic', 'پلی‌تکنیک', 'polytechnique'],
        ];

        foreach ($institutions as $name => $variants) {
            foreach ($variants as $variant) {
                if (stripos($text, $variant) !== false) {
                    return $name;
                }
            }
        }
        return '';
    }

    protected function extractGraduationDate(string $text): string
    {
        if (preg_match('/(?:13|20)\d{2}\s*(?:-|to|تا)\s*(?:13|20)\d{2}/', $text, $match)) {
            return $match[0];
        }
        if (preg_match('/(?:graduated|graduation|فارغ التحصیل|تحصیلات تمام)\s*(?:in|on|در)?\s*(\d{4})/i', $text, $match)) {
            return $match[1];
        }
        return '';
    }
}