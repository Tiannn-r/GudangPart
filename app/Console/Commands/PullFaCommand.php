<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\FaSync\FaPullService;
use Illuminate\Console\Command;

class PullFaCommand extends Command
{
    protected $signature = 'gudang:pull-fa
                            {product=P9 : Kode produk fa_pull (mis. P9)}
                            {--mode=delta : Mode sinkronisasi (delta atau full)}
                            {--initial : Tandai sebagai initial seeding agar melewati circuit breaker}
                            {--trigger=cli : Sumber pemicu (cli atau cron)}';

    protected $description = 'Tarik snapshot data produksi secara read-only dari database FA (5 flat VIEW)';

    public function __construct(
        private readonly FaPullService $pullService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $code = strtoupper(trim((string) $this->argument('product')));
        $mode = in_array($this->option('mode'), ['delta', 'full'], true) ? (string) $this->option('mode') : 'delta';
        $isInitial = (bool) $this->option('initial');
        $trigger = (string) ($this->option('trigger') ?: 'cli');

        $product = Product::where('code', $code)->first();
        if (!$product) {
            $this->error("Produk '{$code}' tidak ditemukan.");
            return self::FAILURE;
        }

        $result = $this->pullService->pull($product, $mode, $trigger, $isInitial);

        if ($result['ok']) {
            $this->info($result['message']);
            return self::SUCCESS;
        }

        if ($result['status'] === 'disabled' || $result['status'] === 'locked') {
            $this->warn($result['message']);
            return self::SUCCESS;
        }

        $this->error($result['message']);
        return self::FAILURE;
    }
}
