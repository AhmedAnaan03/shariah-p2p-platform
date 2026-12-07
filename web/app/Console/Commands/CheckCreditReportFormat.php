<?php

namespace App\Console\Commands;

use App\Exceptions\RiskServiceUnavailable;
use App\Services\CreditReportClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * PB-69: check that the parser understands a credit report's layout, without revealing anything
 * in it. Prints only the PDF type and, for each section and field, whether it was found (yes or
 * no). It never prints, logs or stores a value from the report: the file is read into memory,
 * sent to the risk service (POST /credit-report/format), and dropped.
 *
 *   php artisan credit-report:check-format /path/to/report.pdf
 *
 * For the developer to run on a real report on their own machine, to see whether the parser
 * would read it. Everything else in the project only ever uses SAMPLE reports.
 *
 * What is printed is safe by construction, not by trusting the answer: only names made of
 * lowercase letters, digits, dots and underscores, each with a true or false; a PDF type from a
 * fixed list. Anything else in the answer is dropped and only counted.
 */
#[Signature('credit-report:check-format {path : The credit report PDF}')]
#[Description('Show which sections and fields of a credit report the parser finds (yes/no only, never a value)')]
class CheckCreditReportFormat extends Command
{
    public const PDF_TYPES = ['text', 'image_only', 'invalid'];

    private const NAME = '/^[a-z][a-z0-9_.]{0,63}$/';

    private const MAX_BYTES = 10 * 1024 * 1024;

    public function handle(CreditReportClient $client): int
    {
        $path = (string) $this->argument('path');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('That file doesn\'t exist or can\'t be read.');

            return self::FAILURE;
        }
        if (filesize($path) > self::MAX_BYTES) {
            $this->error('The file is larger than 10 MB.');

            return self::FAILURE;
        }

        try {
            $answer = $client->format((string) file_get_contents($path));
        } catch (RiskServiceUnavailable) {
            // Not the exception's message: keep the output to what this command controls.
            $this->error('The risk service didn\'t answer. Start it (composer run dev) and try again.');

            return self::FAILURE;
        }

        $dropped = 0;
        $type = in_array($answer['pdf_type'] ?? null, self::PDF_TYPES, true) ? $answer['pdf_type'] : 'unknown';
        $this->line('PDF type: '.$type);
        $this->line('Title "Self Inquiry Consumer Credit Report" found: '.$this->yesNo($answer['title_found'] ?? null, $dropped));

        foreach (['sections' => 'Section', 'fields' => 'Field'] as $key => $heading) {
            $rows = [];
            foreach ((array) ($answer[$key] ?? []) as $name => $found) {
                if (is_string($name) && preg_match(self::NAME, $name) && is_bool($found)) {
                    $rows[] = [$name, $found ? 'yes' : 'no'];
                } else {
                    $dropped++;
                }
            }
            $this->table([$heading, 'Found'], $rows);
        }

        if ($dropped > 0) {
            $this->warn("{$dropped} part(s) of the answer weren't a name with yes or no, so they weren't shown.");
        }

        return self::SUCCESS;
    }

    private function yesNo(mixed $value, int &$dropped): string
    {
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }
        $dropped++;

        return 'unknown';
    }
}
