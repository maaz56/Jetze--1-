<?php

namespace App\Console\Commands;

use App\Exceptions\TamaraCheckoutException;
use App\Services\TamaraService;
use Illuminate\Console\Command;

class RegisterTamaraWebhook extends Command
{
    protected $signature = 'payments:tamara:register-webhook
        {url? : HTTPS webhook URL (defaults to TAMARA_WEBHOOK_URL)}
        {--update= : Update the webhook with this ID instead of registering a new one}
        {--show= : Show the webhook with this ID}
        {--delete= : Delete the webhook with this ID}';

    protected $description = 'Register, update, show or delete the Tamara order webhook for the configured token.';

    public function handle(TamaraService $tamaraService): int
    {
        try {
            if ($this->option('show')) {
                $this->printWebhook($tamaraService->retrieveWebhook((string) $this->option('show')));

                return self::SUCCESS;
            }

            if ($this->option('delete')) {
                $tamaraService->deleteWebhook((string) $this->option('delete'));
                $this->info('Deleted Tamara webhook '.$this->option('delete').'.');

                return self::SUCCESS;
            }

            $url = (string) ($this->argument('url') ?: config('services.tamara.webhook_url'));
            if (! filter_var($url, FILTER_VALIDATE_URL) || ! str_starts_with(strtolower($url), 'https://')) {
                $this->error('Provide an HTTPS webhook URL or set TAMARA_WEBHOOK_URL.');

                return self::FAILURE;
            }

            // Tamara has no "list webhooks" endpoint, so a re-run would create a
            // duplicate: use --update=<webhook_id> to change an existing one.
            $result = $this->option('update')
                ? $tamaraService->updateWebhook((string) $this->option('update'), $url, TamaraService::WEBHOOK_EVENTS)
                : $tamaraService->registerWebhook($url, TamaraService::WEBHOOK_EVENTS);

            $this->info(sprintf(
                '%s %s Tamara webhook %s: %s',
                $this->option('update') ? 'Updated' : 'Registered',
                $tamaraService->isSandbox() ? 'sandbox' : 'live',
                $result['webhook_id'] ?? '',
                $url,
            ));
            $this->line('Keep this webhook ID: Tamara cannot list webhooks, and it is needed for --update, --show and --delete.');

            return self::SUCCESS;
        } catch (TamaraCheckoutException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /** @param array<string, mixed> $webhook */
    private function printWebhook(array $webhook): void
    {
        $this->table(['Webhook ID', 'URL', 'Events'], [[
            $webhook['webhook_id'] ?? '',
            $webhook['url'] ?? '',
            implode(', ', (array) ($webhook['events'] ?? [])),
        ]]);
    }
}
