<?php

/**
 * @file
 * Shows the FreeUnit status of the Drupal worktree applications.
 *
 * scripts/makefile/wt.mk (make wt-list) runs it in the php container.
 *
 * Usage: curl -s --unix-socket /run/control.unit.sock http://localhost/status
 *   | php wt-status.php <name>...
 *   name: Unit application name, for example d11 or d12.
 * Prints one line for each name, then the loaded PHP modules.
 */

$status = json_decode((string) stream_get_contents(STDIN), TRUE);
if (!is_array($status)) {
  fwrite(STDERR, "No valid status JSON from Unit on stdin\n");
  exit(1);
}

foreach (array_slice($argv, 1) as $name) {
  $app = $status['applications'][$name] ?? NULL;
  if (!is_array($app)) {
    echo "$name: not in the Unit config (run make reload)\n";
    continue;
  }
  $p = $app['processes'] ?? [];
  printf("%s: processes running=%d starting=%d idle=%d, requests active=%d\n", $name, $p['running'] ?? 0, $p['starting'] ?? 0, $p['idle'] ?? 0, $app['requests']['active'] ?? 0);
}

// One module is an object, more than one module is a list of objects.
$m = $status['modules']['php'] ?? [];
$m = isset($m['version']) ? [$m] : $m;
$versions = is_array($m) ? array_column($m, 'version') : [];
echo 'PHP modules: ', $versions ? implode(', ', $versions) : 'none', "\n";
