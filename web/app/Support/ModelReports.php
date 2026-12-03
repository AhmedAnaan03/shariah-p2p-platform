<?php

namespace App\Support;

/**
 * Figures the public landing page shows about the risk model (PB-64), read from the reports the
 * training run commits in risk-service/reports, so the page can never drift from what was
 * measured.
 *
 * - `gradeBands()`: the observed default rate of each grade on the holdout (PB-22,
 *   grade-bands-holdout.csv), and the number of holdout loans.
 * - `factorWeights()`: each feature's share of the model's total mean |SHAP| (PB-23,
 *   shap-global.csv), used only for the relative length of the sample's factor bars.
 *
 * Both return null when the file is missing or malformed; the page then leaves that piece out
 * rather than showing a made-up figure.
 */
final class ModelReports
{
    public const GRADE_BANDS = 'reports/grade-bands-holdout.csv';

    public const SHAP_GLOBAL = 'reports/shap-global.csv';

    /**
     * @return array{grades: list<array{grade: string, rate: float, loans: int}>, loans: int}|null
     */
    public static function gradeBands(): ?array
    {
        $rows = self::rows(self::GRADE_BANDS);
        if ($rows === null) {
            return null;
        }

        $grades = [];
        foreach ($rows as $row) {
            if (! isset($row['grade'], $row['loans'], $row['observed default rate']) || ! is_numeric($row['observed default rate'])) {
                return null;
            }
            $grades[] = ['grade' => $row['grade'], 'rate' => round((float) $row['observed default rate'] * 100, 1), 'loans' => (int) $row['loans']];
        }

        if (array_column($grades, 'grade') !== ['A', 'B', 'C', 'D', 'E']) {
            return null;
        }

        return ['grades' => $grades, 'loans' => array_sum(array_column($grades, 'loans'))];
    }

    /**
     * Share of the model's total mean |SHAP| for each of `$features`, keyed by feature.
     *
     * @param  list<string>  $features
     * @return array<string, float>|null
     */
    public static function factorWeights(array $features): ?array
    {
        $rows = self::rows(self::SHAP_GLOBAL);
        if ($rows === null) {
            return null;
        }

        $shares = [];
        foreach ($rows as $row) {
            if (in_array($row['feature'] ?? null, $features, true) && is_numeric($row['share of total'] ?? null)) {
                $shares[$row['feature']] = round((float) $row['share of total'], 4);
            }
        }

        return count($shares) === count($features) ? $shares : null;
    }

    /**
     * The CSV as a list of rows keyed by its header, or null if it can't be read.
     *
     * @return list<array<string, string>>|null
     */
    private static function rows(string $file): ?array
    {
        $path = base_path('../risk-service/'.$file);
        if (! is_readable($path) || ($handle = fopen($path, 'r')) === false) {
            return null;
        }

        $header = fgetcsv($handle, escape: '');
        $rows = [];
        while ($header && ($line = fgetcsv($handle, escape: '')) !== false) {
            if (count($line) === count($header)) {
                $rows[] = array_combine($header, $line);
            }
        }
        fclose($handle);

        return $rows === [] ? null : $rows;
    }
}
