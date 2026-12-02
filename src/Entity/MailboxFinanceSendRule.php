<?php

namespace App\Entity;

use App\Entity\Traits\TimeStampAbleTrait;
use App\Repository\MailboxFinanceSendRuleRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: MailboxFinanceSendRuleRepository::class)]
#[ORM\Table(name: 'shop_mailbox_finance_send_rule')]
#[ORM\Index(name: 'idx_mailbox_finance_rule_match', columns: ['mailbox_id', 'message_group', 'is_active'])]
#[ORM\HasLifecycleCallbacks]
class MailboxFinanceSendRule
{
    use TimeStampAbleTrait;

    public const TYPE_EXPENSE = 'expense';
    public const TYPE_INCOME = 'income';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $name = '';

    #[ORM\ManyToOne(targetEntity: MailboxAccount::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?MailboxAccount $mailbox = null;

    /** Message group name (from mailbox allowlist email|Group). */
    #[ORM\Column(name: 'message_group', length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $messageGroup = '';

    #[ORM\Column]
    #[Assert\Positive]
    private int $financeClientId = 1;

    #[ORM\Column]
    #[Assert\Positive]
    private int $financeParticipantId = 1;

    /** Finance account id. 0 = auto-pick UAH account for the client. */
    #[ORM\Column(options: ['default' => 0])]
    private int $financeAccountId = 0;

    /** Finance expense/income category id. 0 = auto-pick default category. */
    #[ORM\Column(options: ['default' => 0])]
    private int $financeCategoryId = 0;

    #[ORM\Column(length: 16, options: ['default' => self::TYPE_EXPENSE])]
    #[Assert\Choice(choices: [self::TYPE_EXPENSE, self::TYPE_INCOME])]
    private string $operationType = self::TYPE_EXPENSE;

    #[ORM\Column(length: 8, options: ['default' => 'UAH'])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 8)]
    private string $currency = 'UAH';

    #[ORM\Column(options: ['default' => true])]
    private bool $isActive = true;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = trim($name);

        return $this;
    }

    public function getMailbox(): ?MailboxAccount
    {
        return $this->mailbox;
    }

    public function setMailbox(?MailboxAccount $mailbox): static
    {
        $this->mailbox = $mailbox;

        return $this;
    }

    public function getMessageGroup(): string
    {
        return $this->messageGroup;
    }

    public function setMessageGroup(string $messageGroup): static
    {
        $this->messageGroup = trim($messageGroup);

        return $this;
    }

    public function getFinanceClientId(): int
    {
        return $this->financeClientId;
    }

    public function setFinanceClientId(int $financeClientId): static
    {
        $this->financeClientId = max(1, $financeClientId);

        return $this;
    }

    public function getFinanceParticipantId(): int
    {
        return $this->financeParticipantId;
    }

    public function setFinanceParticipantId(int $financeParticipantId): static
    {
        $this->financeParticipantId = max(1, $financeParticipantId);

        return $this;
    }

    public function getFinanceAccountId(): int
    {
        return $this->financeAccountId;
    }

    public function setFinanceAccountId(int $financeAccountId): static
    {
        $this->financeAccountId = max(0, $financeAccountId);

        return $this;
    }

    public function getFinanceCategoryId(): int
    {
        return $this->financeCategoryId;
    }

    public function setFinanceCategoryId(int $financeCategoryId): static
    {
        $this->financeCategoryId = max(0, $financeCategoryId);

        return $this;
    }

    public function getOperationType(): string
    {
        return $this->operationType;
    }

    public function setOperationType(string $operationType): static
    {
        $normalized = strtolower(trim($operationType));
        $this->operationType = \in_array($normalized, [self::TYPE_EXPENSE, self::TYPE_INCOME], true)
            ? $normalized
            : self::TYPE_EXPENSE;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $normalized = strtoupper(trim($currency));
        $this->currency = $normalized !== '' ? mb_substr($normalized, 0, 8) : 'UAH';

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function __toString(): string
    {
        return $this->name !== '' ? $this->name : sprintf('Finance rule #%s', $this->id ?? '?');
    }
}
