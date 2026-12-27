<?php

namespace App\Console\Commands;

use App\Jobs\DeliverPartnerWebhook;
use App\Services\Integrations\PartnerWebhook;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class DispatchPartnerWebhooks extends Command
{
    protected $signature = 'webhooks:dispatch {--retry= : Explicit failed delivery UUID to requeue}';
    protected $description = 'Queue due partner deliveries or requeue a failed delivery with its original event ID';

    public function handle(): int
    {
        $settings = PartnerWebhook::settings();
        if (!PartnerWebhook::destination($settings)) {
            $this->warn('Partner webhooks are disabled or misconfigured.');
            return self::SUCCESS;
        }
        if ($id = $this->option('retry')) {
            $count = DB::table('partner_webhook_deliveries')->where('id', $id)->where('company_id', $settings['company_id'])
                ->where('destination_hash', hash('sha256', $settings['url']))->whereNotNull('failed_at')
                ->whereNull('delivered_at')->update(['failed_at' => null, 'next_attempt_at' => now(), 'attempts' => 0, 'updated_at' => now()]);
            if (!$count) return self::FAILURE;
        }
        DB::table('partner_webhook_deliveries')->whereNull('delivered_at')->whereNull('failed_at')
            ->where('next_attempt_at', '<=', now())->orderBy('next_attempt_at')->limit(100)->pluck('id')
            ->each(fn ($id) => DeliverPartnerWebhook::dispatch($id));
        return self::SUCCESS;
    }
}
