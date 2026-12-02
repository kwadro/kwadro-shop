<?php

namespace App\Command;

use App\Entity\MailboxAccount;
use App\Entity\MailboxMessage;
use App\Repository\MailboxAccountRepository;
use App\Repository\MailboxMessageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:mailbox:reset-finance-status',
    description: 'Reset mailbox message finance statuses back to "received"',
)]
final class MailboxResetFinanceStatusCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MailboxMessageRepository $messageRepository,
        private readonly MailboxAccountRepository $accountRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('account', null, InputOption::VALUE_REQUIRED, 'Mailbox account id or name (optional)')
            ->addOption('group', null, InputOption::VALUE_REQUIRED, 'Message group (optional)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show how many messages would be reset without updating');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $mailbox = null;
        $accountOpt = $input->getOption('account');
        if ($accountOpt !== null && trim((string) $accountOpt) !== '') {
            $mailbox = $this->resolveMailbox((string) $accountOpt);
            if (!$mailbox instanceof MailboxAccount) {
                $io->error(sprintf('Mailbox account "%s" was not found.', (string) $accountOpt));

                return Command::FAILURE;
            }
        }

        $group = $input->getOption('group');
        $group = $group !== null ? trim((string) $group) : null;
        if ($group === '') {
            $group = null;
        }

        $countQb = $this->messageRepository->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->andWhere('m.folder = :folder')
            ->andWhere('m.financeStatus != :received')
            ->setParameter('folder', MailboxMessage::FOLDER_INBOX)
            ->setParameter('received', MailboxMessage::FINANCE_STATUS_RECEIVED);

        if ($mailbox instanceof MailboxAccount) {
            $countQb->andWhere('m.mailbox = :mailbox')->setParameter('mailbox', $mailbox);
        }
        if ($group !== null) {
            $countQb->andWhere('m.messageGroup = :group')->setParameter('group', $group);
        }

        $count = (int) $countQb->getQuery()->getSingleScalarResult();

        $scope = [];
        if ($mailbox instanceof MailboxAccount) {
            $scope[] = sprintf('account="%s"', $mailbox->getName());
        }
        if ($group !== null) {
            $scope[] = sprintf('group="%s"', $group);
        }
        $scopeLabel = $scope !== [] ? implode(', ', $scope) : 'all inbox messages';

        if ($count === 0) {
            $io->success(sprintf('No messages to reset found (%s).', $scopeLabel));

            return Command::SUCCESS;
        }

        if ($input->getOption('dry-run')) {
            $io->note(sprintf('Dry-run: %d message(s) would be reset to "received" (%s).', $count, $scopeLabel));

            return Command::SUCCESS;
        }

        $updateQb = $this->messageRepository->createQueryBuilder('m')
            ->update()
            ->set('m.financeStatus', ':newStatus')
            ->andWhere('m.folder = :folder')
            ->andWhere('m.financeStatus != :currentReceived')
            ->setParameter('newStatus', MailboxMessage::FINANCE_STATUS_RECEIVED)
            ->setParameter('currentReceived', MailboxMessage::FINANCE_STATUS_RECEIVED)
            ->setParameter('folder', MailboxMessage::FOLDER_INBOX);

        if ($mailbox instanceof MailboxAccount) {
            $updateQb->andWhere('m.mailbox = :mailbox')->setParameter('mailbox', $mailbox);
        }
        if ($group !== null) {
            $updateQb->andWhere('m.messageGroup = :group')->setParameter('group', $group);
        }

        $updated = (int) $updateQb->getQuery()->execute();
        $this->entityManager->clear();

        $io->success(sprintf('Reset %d message(s) to "received" (%s).', $updated, $scopeLabel));

        return Command::SUCCESS;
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
