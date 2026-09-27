<?php

use App\Models\Shop;
use App\Models\User;
use App\Services\DemoCatalog;
use App\Services\SummaryService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;
use Symfony\Component\Process\Process;

Artisan::command('summaries:rebuild {shop? : Shop id (all shops when omitted)}', function (SummaryService $summaries) {
    $shops = $this->argument('shop') ? Shop::whereKey($this->argument('shop'))->get() : Shop::all();
    foreach ($shops as $shop) {
        $summaries->rebuild($shop->id);
        $this->info("Rebuilt daily summaries for #{$shop->id} {$shop->name}");
    }
})->purpose('Recompute the dashboard daily_summaries table from raw sales and returns');

Artisan::command('demo:catalog {shop : Shop id, or the owner\'s email / mobile} {type : grocery | cosmetics | general | all} {--sales=0 : Also generate this many days of sample sales}', function (DemoCatalog $catalog) {
    $key = $this->argument('shop');
    $shop = Shop::find($key) ?? User::where('email', $key)->orWhere('mobile', $key)->first()?->shop;
    if (! $shop) {
        $this->error("No shop found for [$key].");

        return 1;
    }

    $types = $this->argument('type') === 'all' ? array_keys(DemoCatalog::TYPES) : [$this->argument('type')];
    foreach ($types as $type) {
        $r = $catalog->load($shop, $type, (int) $this->option('sales'));
        $this->info("{$shop->name}: {$type} — {$r['created']} products added, {$r['skipped']} already there, {$r['sales']} sample sales");
    }
})->purpose('Load a 100-product demo catalogue into a shop');

Artisan::command('demo:reset', function () {
    // Rebuild the shared public demo shop from scratch so every visitor sees a clean demo.
    $login = config('shopkeeper.demo.login');
    $old = User::where('email', $login)->orWhere('mobile', $login)->first();
    if ($old && ! $old->shop->is_demo) {
        $this->error("{$login} belongs to \"{$old->shop->name}\", which is not the demo shop. Nothing was deleted.");

        return 1;
    }
    $old?->shop->purge();

    $this->call('db:seed', ['--class' => config('shopkeeper.demo.seeder'), '--force' => true]);
    $this->info('Public demo shop reset.');
})->purpose('Recreate the public demo shop (runs nightly)');

Artisan::command('backup:database {--keep=30 : Days of backups to keep}', function () {
    $config = config('database.connections.'.config('database.default'));
    if (($config['driver'] ?? null) !== 'mysql') {
        $this->error('backup:database supports MySQL only.');

        return 1;
    }

    $dir = storage_path('app/backups');
    File::ensureDirectoryExists($dir);
    $file = $dir.'/'.$config['database'].'-'.now()->format('Y-m-d_His').'.sql';

    $process = new Process([
        env('MYSQLDUMP_PATH', 'mysqldump'),
        '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'],
        '--single-transaction', '--quick', '--routines', '--result-file='.$file, $config['database'],
    ], null, ['MYSQL_PWD' => (string) $config['password']]);
    $process->setTimeout(3600)->run();

    if (! $process->isSuccessful()) {
        $this->error(trim($process->getErrorOutput()) ?: 'mysqldump failed');

        return 1;
    }

    $gz = gzopen($file.'.gz', 'wb9');
    $in = fopen($file, 'rb');
    while (! feof($in)) {
        gzwrite($gz, fread($in, 1 << 20));
    }
    fclose($in);
    gzclose($gz);
    File::delete($file);

    $cutoff = now()->subDays((int) $this->option('keep'))->getTimestamp();
    foreach (File::files($dir) as $old) {
        if ($old->getMTime() < $cutoff) {
            File::delete($old->getPathname());
        }
    }

    $this->info('Backup written to '.$file.'.gz');
})->purpose('Dump the database to storage/app/backups and prune old backups');

Schedule::command('backup:database')->dailyAt('03:00')->timezone('Asia/Dhaka');
Schedule::command('demo:reset')->dailyAt('04:00')->timezone('Asia/Dhaka');
