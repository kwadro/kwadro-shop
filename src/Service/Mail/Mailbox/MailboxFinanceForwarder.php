<?php

namespace App\Service\Mail\Mailbox;

use App\Entity\MailboxAccount;
use App\Entity\MailboxFinanceSendRule;
use App\Entity\MailboxMessage;
use App\Repository\MailboxFinanceSendRuleRepository;
use App\Repository\MailboxMessageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final class MailboxFinanceForwarder
{
    /** @var array<string, int> */
    private array $resolvedAccountCache = [];

    /** @var array<string, int> */
    private array $resolvedCategoryCache = [];

    /** @var array<string, true> amount|balance pairs already sent in this process run */
    private array $sentAmountBalanceKeys = [];

    public function __construct(
        private readonly MailboxFinanceSendRuleRepository $ruleRepository,
        private readonly MailboxMessageRepository $messageRepository,
        private readonly PrivatBankSmsExpenseParser $parser,
        private readonly FinanceApiClient $financeApiClient,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Forward newly imported inbox messages that match active rules.
     *
     * @param list<MailboxMessage> $messages
     *
     * @return array{sent: int, skipped: int, ignored: int, duplicates: int, failed: int}
     */
    public function processImported(array $messages): array
    {
        $sent = 0;
        $skipped = 0;
        $ignored = 0;
        $duplicates = 0;
        $failed = 0;

        foreach ($messages as $message) {
            if (!$message instanceof MailboxMessage) {
                continue;
            }
            $result = $this->processMessage($message);
            if ($result === 'sent') {
                ++$sent;
            } elseif ($result === 'ignored') {
                ++$ignored;
            } elseif ($result === 'duplicate') {
                ++$duplicates;
            } elseif ($result === 'failed') {
                ++$failed;
            } else {
                ++$skipped;
            }
        }

        if ($sent > 0 || $ignored > 0 || $duplicates > 0 || $failed > 0) {
            $this->entityManager->flush();
        }

        return [
            'sent' => $sent,
            'skipped' => $skipped,
            'ignored' => $ignored,
            'duplicates' => $duplicates,
            'failed' => $failed,
        ];
    }

    /**
     * @return array{sent: int, skipped: int, ignored: int, duplicates: int, failed: int}
     */
    public function processReceivedMatchingRules(
        ?MailboxAccount $mailbox = null,
        ?string $messageGroup = null,
        int $limit = 500
    ): array {
        $rules = $mailbox instanceof MailboxAccount && $messageGroup !== null && trim($messageGroup) !== ''
            ? $this->ruleRepository->findActiveMatching($mailbox, $messageGroup)
            : $this->ruleRepository->findActive();

        if ($rules === []) {
            return ['sent' => 0, 'skipped' => 0, 'ignored' => 0, 'duplicates' => 0, 'failed' => 0];
        }

        $sent = 0;
        $skipped = 0;
        $ignored = 0;
        $duplicates = 0;
        $failed = 0;
        $remaining = max(1, $limit);

        foreach ($rules as $rule) {
            if ($remaining <= 0) {
                break;
            }
            $messages = $this->messageRepository->findReceivedForFinanceRule($rule, $remaining);
            foreach ($messages as $message) {
                $result = $this->processMessage($message, $rule);
                if ($result === 'sent') {
                    ++$sent;
                    --$remaining;
                } elseif ($result === 'ignored') {
                    ++$ignored;
                    --$remaining;
                } elseif ($result === 'duplicate') {
                    ++$duplicates;
                    --$remaining;
                } elseif ($result === 'failed') {
                    ++$failed;
                    --$remaining;
                } else {
                    ++$skipped;
                }
            }
        }

        if ($sent > 0 || $ignored > 0 || $duplicates > 0 || $failed > 0) {
            $this->entityManager->flush();
        }

        return [
            'sent' => $sent,
            'skipped' => $skipped,
            'ignored' => $ignored,
            'duplicates' => $duplicates,
            'failed' => $failed,
        ];
    }

    /**
     * @return array{sent: int, skipped: int, ignored: int, duplicates: int, failed: int}
     */
    public function processReceivedWithTarget(
        MailboxAccount $mailbox,
        string $messageGroup,
        int $clientId,
        int $participantId,
        int $accountId = 0,
        int $categoryId = 0,
        string $operationType = MailboxFinanceSendRule::TYPE_EXPENSE,
        string $currency = 'UAH',
        int $limit = 500,
    ): array {
        $rule = (new MailboxFinanceSendRule())
            ->setName('CLI')
            ->setMailbox($mailbox)
            ->setMessageGroup($messageGroup)
            ->setFinanceClientId($clientId)
            ->setFinanceParticipantId($participantId)
            ->setFinanceAccountId($accountId)
            ->setFinanceCategoryId($categoryId)
            ->setOperationType($operationType)
            ->setCurrency($currency)
            ->setIsActive(true);

        $messages = $this->messageRepository->findReceivedForMailboxGroup($mailbox, $messageGroup, $limit);

        $sent = 0;
        $skipped = 0;
        $ignored = 0;
        $duplicates = 0;
        $failed = 0;

        foreach ($messages as $message) {
            $result = $this->processMessage($message, $rule);
            //echo $message->getId().'-'.($message->isFinanceReceived()?'yes':'no') .'-'.$result.PHP_EOL;
            echo $message->getId().'-'.($message->getMailbox() instanceof MailboxAccount ?'yes':'no') .'-'.$result.PHP_EOL;
            if ($result === 'sent') {
                ++$sent;
            } elseif ($result === 'ignored') {
                ++$ignored;
            } elseif ($result === 'duplicate') {
                ++$duplicates;
            } elseif ($result === 'failed') {
                ++$failed;
            } else {
                ++$skipped;
            }
        }

        if ($sent > 0 || $ignored > 0 || $duplicates > 0 || $failed > 0) {
            $this->entityManager->flush();
        }

        return [
            'sent' => $sent,
            'skipped' => $skipped,
            'ignored' => $ignored,
            'duplicates' => $duplicates,
            'failed' => $failed,
        ];
    }

    /**
     * @param MailboxMessage $message
     * @param MailboxFinanceSendRule|null $forcedRule
     * @return 'sent'|'skipped'|'ignored'|'duplicate'|'failed'
     */
    public function processMessage(MailboxMessage $message, ?MailboxFinanceSendRule $forcedRule = null): string
    {
        if ($message->getFolder() !== MailboxMessage::FOLDER_INBOX) {
            return 'skipped';
        }
        if (!$message->isFinanceReceived()) {
            return 'skipped';
        }

        $mailbox = $message->getMailbox();
        if (!$mailbox instanceof MailboxAccount) {
            return 'skipped';
        }

        $rule = $forcedRule;
        if ($rule === null) {
            $matches = $this->ruleRepository->findActiveMatching($mailbox, $message->getMessageGroup());
            $rule = $matches[0] ?? null;
        }
        if (!$rule instanceof MailboxFinanceSendRule) {
            return 'skipped';
        }

        $content = $this->parser->extractContent(
            $message->getBodyHtml()
        );

//        if( $message->getId() == 874 ){
//            var_dump($content);
//            var_dump($parsed);
//            exit;
//        }


        if ($this->isCardToCardTransfer($content)) {
            $message->setFinanceStatus(MailboxMessage::FINANCE_STATUS_CARD_TRANSFER);
            $this->logger->info('Mailbox finance forward ignored: card-to-card transfer.', [
                'message_id' => $message->getId(),
            ]);

            return 'ignored';
        }

        $parsed = $this->parser->parseBankTransaction($content);

        if ($parsed['amount'] === 0.0) {
            $this->logger->info('Mailbox finance forward skipped: amount/description not found.', [
                'message_id' => $message->getId(),
            ]);

            return 'skipped';
        }

        if ($this->isCardToCardTransfer($parsed['description'])) {
            $message->setFinanceStatus(MailboxMessage::FINANCE_STATUS_CARD_TRANSFER);
            $this->logger->info('Mailbox finance forward ignored: card-to-card transfer.', [
                'message_id' => $message->getId(),
            ]);

            return 'ignored';
        }

        if (!$this->financeApiClient->isConfigured()) {
            $this->logger->warning('Mailbox finance forward skipped: Finance API is not configured.');

            return 'failed';
        }

        try {
            // "+" => income, "-" => expense; unsigned amounts keep the rule default.
            $operationType = match ($parsed['sign'] ?? '') {
                '+' => MailboxFinanceSendRule::TYPE_INCOME,
                '-' => MailboxFinanceSendRule::TYPE_EXPENSE,
                default => $rule->getOperationType(),
            };

            $accountId = $this->resolveAccountId($rule);
            $categoryId = $this->resolveCategoryId($rule, $operationType);
            if ($accountId <= 0 || $categoryId <= 0) {
                $this->logger->warning('Mailbox finance forward skipped: account/category could not be resolved.', [
                    'message_id' => $message->getId(),
                    'client_id' => $rule->getFinanceClientId(),
                    'account_id' => $accountId,
                    'category_id' => $categoryId,
                    'type' => $operationType,
                ]);

                return 'failed';
            }

            $balance = $parsed['balance'] ?? null;
            if (\is_string($balance) && $balance !== '') {
                $dupKey = $accountId . '|' . $parsed['amount'] . '|' . $balance;
                if (isset($this->sentAmountBalanceKeys[$dupKey])) {
                    $message->setFinanceStatus(MailboxMessage::FINANCE_STATUS_DUPLICATE);

                    return 'duplicate';
                }
            }

            $payload = [
                'account_id' => $accountId,
                'participant_id' => $rule->getFinanceParticipantId(),
                'type' => $operationType,
                'amount' => $parsed['amount'],
                'currency' => $rule->getCurrency(),
                'category_id' => $categoryId,
                'description' => $parsed['description'],
                // Operation date = when the mailbox message was received.
                'created_at' => $message->getReceivedAt()->format(\DateTimeInterface::ATOM),
            ];
            if (\is_string($balance) && $balance !== '') {
                $payload['balance'] = $balance;
            }

            $this->financeApiClient->createOperation($rule->getFinanceClientId(), $payload);

            if (\is_string($balance) && $balance !== '') {
                $this->sentAmountBalanceKeys[$accountId . '|' . $parsed['amount'] . '|' . $balance] = true;
            }

            $message->setFinanceStatus(MailboxMessage::FINANCE_STATUS_SENT);

            return 'sent';
        } catch (FinanceApiConflictException $e) {
            $message->setFinanceStatus(MailboxMessage::FINANCE_STATUS_DUPLICATE);
            $this->logger->info('Mailbox finance forward marked as duplicate transaction.', [
                'message_id' => $message->getId(),
                'error' => $e->getMessage(),
            ]);

            return 'duplicate';
        } catch (\Throwable $e) {
            $this->logger->error('Mailbox finance forward failed.', [
                'message_id' => $message->getId(),
                'error' => $e->getMessage(),
            ]);

            return 'failed';
        }
    }

    private function resolveAccountId(MailboxFinanceSendRule $rule): int
    {
        if ($rule->getFinanceAccountId() > 0) {
            return $rule->getFinanceAccountId();
        }

        $cacheKey = $rule->getFinanceClientId() . '|' . $rule->getCurrency();
        if (isset($this->resolvedAccountCache[$cacheKey])) {
            return $this->resolvedAccountCache[$cacheKey];
        }

        $accounts = $this->financeApiClient->fetchAccounts($rule->getFinanceClientId());
        $currency = strtoupper($rule->getCurrency());
        foreach ($accounts as $account) {
            if (strtoupper((string)($account['currency'] ?? '')) === $currency) {
                $id = (int)($account['id'] ?? 0);
                if ($id > 0) {
                    return $this->resolvedAccountCache[$cacheKey] = $id;
                }
            }
        }

        $fallback = (int)($accounts[0]['id'] ?? 0);
        $this->resolvedAccountCache[$cacheKey] = $fallback;

        return $fallback;
    }

    private function resolveCategoryId(MailboxFinanceSendRule $rule, ?string $operationType = null): int
    {
        $operationType = $operationType ?? $rule->getOperationType();
        // Fixed category only when it matches the resolved operation type
        // (a "+" amount becomes income even if the rule defaults to expense).
        if ($rule->getFinanceCategoryId() > 0 && $operationType === $rule->getOperationType()) {
            return $rule->getFinanceCategoryId();
        }

        $cacheKey = $rule->getFinanceClientId() . '|' . $operationType;
        if (isset($this->resolvedCategoryCache[$cacheKey])) {
            return $this->resolvedCategoryCache[$cacheKey];
        }

        $isIncome = $operationType === MailboxFinanceSendRule::TYPE_INCOME;
        $categories = $isIncome
            ? $this->financeApiClient->fetchIncomeCategories($rule->getFinanceClientId())
            : $this->financeApiClient->fetchExpenseCategories($rule->getFinanceClientId());

        $preferredNames = $isIncome
            ? ['Other income', 'Other', 'Інше']
            : ['Other expense', 'Other', 'Інше', 'Food', 'Entertainment'];

        foreach ($preferredNames as $name) {
            foreach ($categories as $category) {
                if (strcasecmp((string)($category['name'] ?? ''), $name) === 0) {
                    $id = (int)($category['id'] ?? 0);
                    if ($id > 0) {
                        return $this->resolvedCategoryCache[$cacheKey] = $id;
                    }
                }
            }
        }

        $fallback = (int)($categories[0]['id'] ?? 0);
        if ($fallback > 0) {
            return $this->resolvedCategoryCache[$cacheKey] = $fallback;
        }

        // Finance requires a category — create a default one when the client has none.
        $created = $isIncome
            ? $this->financeApiClient->createIncomeCategory($rule->getFinanceClientId(), ['name' => 'Other income'])
            : $this->financeApiClient->createExpenseCategory($rule->getFinanceClientId(), ['name' => 'Other expense']);
        $createdId = (int)($created['id'] ?? 0);
        $this->resolvedCategoryCache[$cacheKey] = $createdId;

        return $createdId;
    }

    private function isCardToCardTransfer(string $text): bool
    {
        $normalized = mb_strtolower(trim($text));
        if ($normalized === '') {
            return false;
        }

        // PrivatBank notifications for moving money between own cards.
        return str_contains($normalized, 'переказ на мою картку *5002') || str_contains($normalized, 'зарахування переказу');
    }
}
