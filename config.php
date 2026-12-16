<?php
// RedLine configuration. Put server-specific overrides in config.local.php (git-ignored),
// which returns an array of the keys to change.
$cfg = [
    'app_name'      => 'RedLine',
    'env'           => getenv('REDLINE_ENV') ?: 'dev',   // 'dev' or 'prod'
    'storage'       => __DIR__ . '/storage',              // outside the web root
    'db_path'       => __DIR__ . '/storage/redline.sqlite',
    'max_upload_mb' => 50,
    'base_url'      => getenv('REDLINE_BASE_URL') ?: '',  // e.g. https://tools.ece.pdx.edu/redline (used in emails)
    'mail_from'     => 'no-reply@pdx.edu',
    'email_domain'  => 'pdx.edu',                         // only @pdx.edu accounts (SPEC §8)
    'timezone'      => 'America/Los_Angeles',             // for display; stored times are UTC
    'retention_days'=> 365,                               // content deleted 1 year after archiving (SPEC §5.8)
];
if (is_file(__DIR__ . '/config.local.php')) {
    $cfg = array_replace($cfg, require __DIR__ . '/config.local.php');
}
return $cfg;
