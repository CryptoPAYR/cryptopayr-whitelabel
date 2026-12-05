<?php
declare(strict_types=1);

class CronController
{
    public function run(): void
    {
        $key = (string) ($_GET['key'] ?? '');
        $expected = (string) wl_config('CRON_KEY', '');
        if ($expected === '' || $key === '' || !hash_equals($expected, $key)) {
            http_response_code(403); echo 'forbidden'; return;
        }
        ignore_user_abort(true);
        set_time_limit(280);
        $out = Cron::run();
        header('Content-Type: application/json');
        echo json_encode(['ok' => true] + $out);
    }
}
