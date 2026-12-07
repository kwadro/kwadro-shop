<?php

namespace App\Command;

use App\Entity\RequestList;
use App\Repository\RequestListRepository;
use App\Service\Request\BotUserAgentClassifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:request-list:mark-bots',
    description: 'Classify existing shop_request_list rows and set is_bot from User-Agent markers',
)]
final class RequestListMarkBotsCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RequestListRepository $requestListRepository,
        private readonly BotUserAgentClassifier $botUserAgentClassifier,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('batch-size', null, InputOption::VALUE_REQUIRED, 'Rows per batch', '500')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Report only, do not write');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $batchSize = max(50, min(5000, (int) $input->getOption('batch-size')));

        $total = (int) $this->requestListRepository->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->getQuery()
            ->getSingleScalarResult();

        if ($total === 0) {
            $io->success('No request list rows to classify.');

            return Command::SUCCESS;
        }

        $io->text(sprintf(
            'Classifying %d request(s) in batches of %d%s…',
            $total,
            $batchSize,
            $dryRun ? ' (dry-run)' : '',
        ));

        $lastId = 0;
        $scanned = 0;
        $markedBot = 0;
        $markedHuman = 0;
        $changed = 0;

        $progress = $io->createProgressBar($total);
        $progress->start();

        while (true) {
            /** @var list<RequestList> $rows */
            $rows = $this->requestListRepository->createQueryBuilder('r')
                ->andWhere('r.id > :lastId')
                ->setParameter('lastId', $lastId)
                ->orderBy('r.id', 'ASC')
                ->setMaxResults($batchSize)
                ->getQuery()
                ->getResult();

            if ($rows === []) {
                break;
            }

            foreach ($rows as $row) {
                $lastId = (int) $row->getId();
                ++$scanned;

                $isBot = $this->botUserAgentClassifier->isLikelyBot($row->getUserAgent());
                if ($isBot) {
                    ++$markedBot;
                } else {
                    ++$markedHuman;
                }

                if ($row->isBot() !== $isBot) {
                    ++$changed;
                    if (!$dryRun) {
                        $row->setIsBot($isBot);
                    }
                }

                $progress->advance();
            }

            if (!$dryRun) {
                $this->em->flush();
            }
            $this->em->clear();
        }

        $progress->finish();
        $io->newLine(2);

        $io->table(
            ['Metric', 'Count'],
            [
                ['Scanned', (string) $scanned],
                ['Would be / marked bot', (string) $markedBot],
                ['Would be / marked human', (string) $markedHuman],
                ['Rows needing update', (string) $changed],
            ],
        );

        if ($dryRun) {
            $io->note('Dry-run: no changes written. Re-run without --dry-run to apply.');
        } else {
            $io->success(sprintf('Updated is_bot on %d row(s).', $changed));
        }

        return Command::SUCCESS;
    }
}
