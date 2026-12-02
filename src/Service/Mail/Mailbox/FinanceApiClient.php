<?php

namespace App\Service\Mail\Mailbox;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Thin client for Finance project internal API (/api/internal/...).
 */
final class FinanceApiClient
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(default::FINANCE_BASE_URL)%')]
        private readonly string $financeBaseUrl,
        #[Autowire('%env(default::FAMILY_INTEGRATION_TOKEN)%')]
        private readonly string $familyIntegrationToken,
    ) {
    }

    public function isConfigured(): bool
    {
        return trim($this->financeBaseUrl) !== '' && trim($this->familyIntegrationToken) !== '';
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function createOperation(int $financeClientId, array $payload): array
    {
        return $this->request('POST', sprintf('/api/internal/clients/%d/operations', $financeClientId), $payload);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchAccounts(int $financeClientId): array
    {
        return $this->fetchList($financeClientId, 'accounts', 'accounts');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchExpenseCategories(int $financeClientId): array
    {
        return $this->fetchList($financeClientId, 'expense-categories', 'expense_categories');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchIncomeCategories(int $financeClientId): array
    {
        return $this->fetchList($financeClientId, 'income-categories', 'income_categories');
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function createExpenseCategory(int $financeClientId, array $payload): array
    {
        return $this->request('POST', sprintf('/api/internal/clients/%d/expense-categories', $financeClientId), $payload);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function createIncomeCategory(int $financeClientId, array $payload): array
    {
        return $this->request('POST', sprintf('/api/internal/clients/%d/income-categories', $financeClientId), $payload);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchList(int $financeClientId, string $pathSegment, string $responseKey): array
    {
        $payload = $this->request('GET', sprintf('/api/internal/clients/%d/%s', $financeClientId, $pathSegment));
        $items = $payload[$responseKey] ?? null;
        if (!\is_array($items)) {
            throw new \RuntimeException(sprintf('Finance API response is missing "%s".', $responseKey));
        }

        return array_values(array_filter($items, static fn ($item): bool => \is_array($item)));
    }

    /**
     * @param array<string, mixed>|null $json
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $json = null): array
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Finance API is not configured (FINANCE_BASE_URL / FAMILY_INTEGRATION_TOKEN).');
        }

        $options = [
            'headers' => [
                'Accept' => 'application/json',
                'X-Family-Token' => $this->familyIntegrationToken,
            ],
            'timeout' => 20,
            'verify_peer' => false,
            'verify_host' => false,
        ];
        if ($json !== null) {
            $options['json'] = $json;
        }

        $response = $this->httpClient->request($method, rtrim($this->financeBaseUrl, '/').$path, $options);
        $status = $response->getStatusCode();
        $content = $response->getContent(false);
        $payload = $content !== '' ? json_decode($content, true) : [];
        if (!\is_array($payload)) {
            $payload = [];
        }

        if ($status >= 400) {
            $message = (string) ($payload['message'] ?? ($content !== '' ? $content : 'Request failed.'));
            if ($status === 409) {
                throw new FinanceApiConflictException($message, $status);
            }
            throw new \RuntimeException(sprintf(
                'Finance API %s failed with status %d: %s',
                $path,
                $status,
                $message,
            ));
        }

        return $payload;
    }
}
