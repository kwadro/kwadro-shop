<?php

namespace App\Repository;

use App\Entity\MailboxAccount;
use App\Entity\MailboxFinanceSendRule;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<MailboxFinanceSendRule> */
class MailboxFinanceSendRuleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MailboxFinanceSendRule::class);
    }

    /** @return list<MailboxFinanceSendRule> */
    public function findActive(): array
    {
        /** @var list<MailboxFinanceSendRule> $rules */
        $rules = $this->createQueryBuilder('r')
            ->innerJoin('r.mailbox', 'm')
            ->addSelect('m')
            ->andWhere('r.isActive = true')
            ->orderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $rules;
    }

    /** @return list<MailboxFinanceSendRule> */
    public function findActiveMatching(MailboxAccount $mailbox, string $messageGroup): array
    {
        $group = trim($messageGroup);

        /** @var list<MailboxFinanceSendRule> $rules */
        $rules = $this->createQueryBuilder('r')
            ->andWhere('r.isActive = true')
            ->andWhere('r.mailbox = :mailbox')
            ->andWhere('r.messageGroup = :group')
            ->setParameter('mailbox', $mailbox)
            ->setParameter('group', $group)
            ->orderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $rules;
    }
}
