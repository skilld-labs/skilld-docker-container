<?php

namespace SkilldDrupal\phpcs;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Reports\Report;

/**
 * PHPCS report in the GitLab Code Quality format.
 *
 * Used by `make phpcs PHPCS_CODEQUALITY=<file>` so the sniffers:phpcs CI job
 * can publish its findings as an artifacts:reports:codequality report.
 *
 * @see https://docs.gitlab.com/ee/ci/testing/code_quality.html#code-quality-report-format
 */
class GitlabReport implements Report {

  /**
   * Container paths mounted by phpcsexec (tests.mk), mapped to project paths.
   *
   * GitLab resolves "location.path" against the repository root, so findings
   * reported inside the phpcs container are rewritten to the files they came
   * from.
   */
  const PATHS = [
    '/work/modules/' => 'web/modules/custom/',
    '/work/themes/' => 'web/themes/custom/',
  ];

  /**
   * {@inheritdoc}
   */
  public function generateFileReport($report, File $phpcsFile, $showSources = FALSE, $width = 80) {
    if ($report['errors'] === 0 && $report['warnings'] === 0) {
      return FALSE;
    }

    $path = $report['filename'];
    foreach (static::PATHS as $from => $to) {
      if (str_starts_with($path, $from)) {
        $path = $to . substr($path, strlen($from));
        break;
      }
    }
    $seen = [];
    foreach ($report['messages'] as $line => $lineErrors) {
      foreach ($lineErrors as $colErrors) {
        foreach ($colErrors as $error) {
          // Fingerprint on what the finding is rather than on its line, so an
          // unchanged violation that only moves keeps its identity between the
          // merge request and its target branch. The occurrence counter keeps
          // repeated identical findings in one file distinct.
          $key = $path . "\0" . $error['source'] . "\0" . $error['message'];
          $seen[$key] = ($seen[$key] ?? 0) + 1;
          $issue = [
            'type' => 'issue',
            'check_name' => $error['source'],
            'description' => $error['message'],
            'categories' => ['Style'],
            'severity' => $error['type'] === 'ERROR' ? 'major' : 'minor',
            'fingerprint' => md5($key . "\0" . $seen[$key]),
            'location' => [
              'path' => $path,
              'lines' => ['begin' => $line],
            ],
          ];
          echo json_encode($issue, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), ',';
        }
      }
    }

    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function generate($cachedData, $totalFiles, $totalErrors, $totalWarnings, $totalFixable, $showSources = FALSE, $width = 80, $interactive = FALSE, $toScreen = TRUE) {
    echo '[', rtrim($cachedData, ','), ']', PHP_EOL;
  }

}
