<?php

/**
 * @file
 * Adds the Drupal 11 and 12 worktrees (wt/d11, wt/d12) to a FreeUnit config.
 *
 * scripts/makefile/reload.sh runs it before it applies docker/unit.json.
 * The routes of the base config are copied for each worktree with the paths
 * and names changed, so the deny list and static file handling stay the same.
 *
 * Usage: php unit-config.php <base.json> <wt-dir>
 *   wt-dir: absolute path of the worktrees as Unit sees it.
 * Prints the config. Without a worktree it prints the base config unchanged.
 */

// Worktree name => PHP version. Keep in sync with scripts/makefile/wt.mk.
const WT_PHP = ['d11' => '8.4', 'd12' => '8.5'];

if ($argc !== 3) {
  fwrite(STDERR, "Usage: php unit-config.php <base.json> <wt-dir>\n");
  exit(1);
}
[, $base_file, $wt_dir] = $argv;
$wt_dir = rtrim($wt_dir, '/');
$base = (string) file_get_contents($base_file);
$config = json_decode($base, TRUE, 512, JSON_THROW_ON_ERROR);

// Unit rejects the full config if the script of one application is missing.
$worktrees = array_filter(WT_PHP, static fn ($name) => is_file("$wt_dir/$name/web/index.php"), ARRAY_FILTER_USE_KEY);
if (!$worktrees) {
  echo $base;
  exit(0);
}

$main_root = $config['applications']['drupal']['targets']['index']['root'] ?? NULL;
$main_pass = $config['listeners']['*:80']['pass'] ?? '';
if (!is_string($main_root) || !preg_match('#^routes/([^/]+)$#', $main_pass, $m) || !isset($config['routes'][$m[1]])) {
  fwrite(STDERR, "$base_file: need application \"drupal\" with targets.index.root and listener \"*:80\" that passes to a named route\n");
  exit(1);
}
$main_route = $m[1];
$main_root = rtrim($main_root, '/');
$route_names = array_keys($config['routes']);

// With more than one PHP module, a plain "php" type takes the newest one.
// Keep the main site on the PHP version of this CLI.
if (($config['applications']['drupal']['type'] ?? '') === 'php') {
  $config['applications']['drupal']['type'] = 'php ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
}

// Route "main" becomes "d12", other routes get the prefix "d12_".
$route_id = static fn (string $route, string $name): string => $route === $main_route ? $name : "{$name}_$route";

$rewrite = static function ($value, string $name) use (&$rewrite, $route_id, $route_names, $main_root, $wt_dir) {
  if (is_array($value)) {
    return array_map(static fn ($v) => $rewrite($v, $name), $value);
  }
  if (!is_string($value)) {
    return $value;
  }
  $value = str_replace($main_root, "$wt_dir/$name/web", $value);
  if (preg_match('#^routes/([^/]+)$#', $value, $m) && in_array($m[1], $route_names, TRUE)) {
    return 'routes/' . $route_id($m[1], $name);
  }
  return preg_replace('#^applications/drupal(/|$)#', "applications/$name$1", $value);
};

$vhosts = [];
foreach ($worktrees as $name => $php) {
  foreach ($route_names as $route) {
    $config['routes'][$route_id($route, $name)] = $rewrite($config['routes'][$route], $name);
  }
  $app = $rewrite($config['applications']['drupal'], $name);
  $app['type'] = "php $php";
  $config['applications'][$name] = $app;

  // d11 on port 8011, d12 on port 8012, and d12.<any domain> on port 80.
  $config['listeners']['*:80' . substr($name, 1)] = ['pass' => "routes/$name"];
  $vhosts[] = ['match' => ['host' => "$name.*"], 'action' => ['pass' => "routes/$name"]];
}
$vhosts[] = ['action' => ['pass' => "routes/$main_route"]];
$config['routes'] = ['vhosts' => $vhosts] + $config['routes'];
$config['listeners']['*:80']['pass'] = 'routes/vhosts';

echo json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
