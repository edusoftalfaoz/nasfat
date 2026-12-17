<?php

namespace App\Support\Results;

/**
 * One implementation of totals, grades, class statistics and positions,
 * shared by file uploads and manual entry (they used to be three diverging copies).
 */
class ResultCalculator
{
    /** Header / array key for a score column, e.g. "1st CA - 20". Must match the downloaded template. */
    public static function columnKey(array $column): string
    {
        return trim((string) ($column['label'] ?? 'Score')) . ' - ' . self::fmt($column['overall_score'] ?? 0);
    }

    /** 20.0 -> "20", 17.5 -> "17.5", 17.456 -> "17.46" */
    public static function fmt(float|int|string|null $n): string
    {
        $n = round((float) $n, 2);

        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.') ?: '0';
    }

    /**
     * @param  array<int|string, array<string, float>>  $scores   studentId => [columnKey => score]
     * @param  array<int, array>                        $grading  rules: [min_score, max_score, grade, remark]
     * @return array<int|string, array>                           card_items structure
     */
    public function compute(array $scores, array $examColumns, array $grading): array
    {
        $items = [];
        $totals = [];

        foreach ($scores as $studentId => $row) {
            $cells = [];
            $total = 0.0;
            foreach ($examColumns as $column) {
                $key = self::columnKey($column);
                $value = round((float) ($row[$key] ?? 0), 2);
                $cells[$key] = self::fmt($value);
                $total += $value;
            }
            $total = round($total, 2);
            $totals[$studentId] = $total;

            ['grade' => $grade, 'remark' => $remark] = $this->grade($total, $grading);

            $items[$studentId] = [
                'scores' => $cells,
                'total' => $this->num($total),
                'grade' => $grade,
                'remark' => $remark,
                'average' => '',
                'highest' => '',
                'lowest' => '',
                'position' => '',
            ];
        }

        if ($totals === []) {
            return [];
        }

        $average = round(array_sum($totals) / count($totals), 2);
        $highest = max($totals);
        // Zero totals are absentees; they shouldn't drag the "lowest" down (unless nobody scored).
        $nonZero = array_filter($totals, fn ($t) => $t > 0);
        $lowest = $nonZero ? min($nonZero) : 0;

        $positions = $this->positions($totals);
        $perStudent = config('results.average_mode', 'class') === 'student';
        $columnCount = max(count($examColumns), 1);

        foreach ($items as $studentId => &$item) {
            $item['average'] = $this->num($perStudent ? round($totals[$studentId] / $columnCount, 2) : $average);
            $item['highest'] = $this->num($highest);
            $item['lowest'] = $this->num($lowest);
            $item['position'] = self::ordinal($positions[$studentId]);
        }

        return $items;
    }

    /** Standard competition ranking: 90, 90, 90, 80 => 1st, 1st, 1st, 4th. */
    public function positions(array $totals): array
    {
        arsort($totals);
        $positions = [];
        $rank = 0;
        $previous = null;
        $index = 0;
        foreach ($totals as $studentId => $total) {
            $index++;
            if ($previous === null || $total !== $previous) {
                $rank = $index;
            }
            $positions[$studentId] = $rank;
            $previous = $total;
        }

        return $positions;
    }

    public function grade(float $total, array $rules): array
    {
        // Exact match first; then fall back to the whole-number part so 69.5 lands in "60–69" rather than "F".
        foreach ([$total, floor($total)] as $candidate) {
            foreach ($rules as $rule) {
                if (isset($rule['min_score'], $rule['max_score']) && $candidate >= $rule['min_score'] && $candidate <= $rule['max_score']) {
                    return ['grade' => $rule['grade'] ?? 'F', 'remark' => $rule['remark'] ?? 'Failed'];
                }
            }
        }

        return ['grade' => 'F', 'remark' => 'Failed'];
    }

    public static function ordinal(int $n): string
    {
        $suffix = 'th';
        if (! in_array($n % 100, [11, 12, 13], true)) {
            $suffix = [1 => 'st', 2 => 'nd', 3 => 'rd'][$n % 10] ?? 'th';
        }

        return $n . $suffix;
    }

    private function num(float $n): int|float
    {
        return floor($n) == $n ? (int) $n : $n;
    }
}