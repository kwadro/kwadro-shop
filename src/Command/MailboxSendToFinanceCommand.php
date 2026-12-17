<?php

namespace App\Command;

use App\Entity\MailboxAccount;
use App\Entity\MailboxFinanceSendRule;
use App\Repository\MailboxAccountRepository;
use App\Service\Mail\Mailbox\MailboxFinanceForwarder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:mailbox:send-to-finance',
    description: 'Send received mailbox messages to the Finance project as expenses',
)]
final class MailboxSendToFinanceCommand extends Command
{
    public function __construct(
        private readonly MailboxAccountRepository $accountRepository,
        private readonly MailboxFinanceForwarder $forwarder,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('account', null, InputOption::VALUE_REQUIRED, 'Mailbox account id or name (e.g. "IRA TSON")')
            ->addOption('group', null, InputOption::VALUE_REQUIRED, 'Message group (e.g. "Приватбанк Іра")')
            ->addOption('client-id', null, InputOption::VALUE_REQUIRED, 'Finance client_id')
            ->addOption('participant-id', null, InputOption::VALUE_REQUIRED, 'Finance participant_id')
            ->addOption('account-id', null, InputOption::VALUE_REQUIRED, 'Finance account_id (optional, auto-resolved by currency)')
            ->addOption('category-id', null, InputOption::VALUE_REQUIRED, 'Finance category_id (optional, auto-resolved)')
            ->addOption('type', null, InputOption::VALUE_REQUIRED, 'Operation type: expense|income', MailboxFinanceSendRule::TYPE_EXPENSE)
            ->addOption('currency', null, InputOption::VALUE_REQUIRED, 'Currency code', 'UAH')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Max messages to process', '500')
            ->addOption('use-rules', null, InputOption::VALUE_NONE, 'Use admin Finance send rules (default when target options are omitted)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $limit = max(1, (int) $input->getOption('limit'));

        $accountOpt = $input->getOption('account');
        $groupOpt = $input->getOption('group');
        $clientId = $input->getOption('client-id');
        $participantId = $input->getOption('participant-id');
        $hasExplicitTarget = $clientId !== null || $participantId !== null;

        if ($hasExplicitTarget) {
            if ($accountOpt === null || $groupOpt === null || $clientId === null || $participantId === null) {
                $io->error('When sending with an explicit Finance target, provide --account, --group, --client-id and --participant-id.');

                return Command::FAILURE;
            }

            $mailbox = $this->resolveMailbox((string) $accountOpt);

            if (!$mailbox instanceof MailboxAccount) {
                $io->error(sprintf('Mailbox account "%s" was not found.', (string) $accountOpt));

                return Command::FAILURE;
            }

            $io->section(sprintf(
                'Sending received messages: mailbox="%s" group="%s" client_id=%d participant_id=%d',
                $mailbox->getName(),
                (string) $groupOpt,
                (int) $clientId,
                (int) $participantId,
            ));

            $result = $this->forwarder->processReceivedWithTarget(
                $mailbox,
                (string) $groupOpt,
                (int) $clientId,
                (int) $participantId,
                (int) ($input->getOption('account-id') ?? 0),
                (int) ($input->getOption('category-id') ?? 0),
                (string) $input->getOption('type'),
                (string) $input->getOption('currency'),
                $limit,
            );
        } else {
            $mailbox = null;
            if ($accountOpt !== null) {
                $mailbox = $this->resolveMailbox((string) $accountOpt);
                if (!$mailbox instanceof MailboxAccount) {
                    $io->error(sprintf('Mailbox account "%s" was not found.', (string) $accountOpt));

                    return Command::FAILURE;
                }
            }

            $group = $groupOpt !== null ? (string) $groupOpt : null;
            if ($mailbox instanceof MailboxAccount && ($group === null || trim($group) === '')) {
                $io->error('Provide --group together with --account when using admin rules filter.');

                return Command::FAILURE;
            }

            $io->section('Sending received messages using admin Finance send rules');
            $result = $this->forwarder->processReceivedMatchingRules($mailbox, $group, $limit);
        }

        $io->success(sprintf(
            'Done. Sent: %d, ignored (card transfer): %d, duplicates: %d, skipped: %d, failed: %d',
            $result['sent'],
            $result['ignored'] ?? 0,
            $result['duplicates'] ?? 0,
            $result['skipped'],
            $result['failed'],
        ));

        return $result['failed'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    private function resolveMailbox(string $accountOpt): ?MailboxAccount
    {
        $accountOpt = trim($accountOpt);
        if ($accountOpt === '') {
            return null;
        }

        if (ctype_digit($accountOpt)) {
            return $this->accountRepository->find((int) $accountOpt);
        }

        return $this->accountRepository->findOneBy(['name' => $accountOpt])
            ?? $this->accountRepository->findOneBy(['email' => $accountOpt]);
    }
}
