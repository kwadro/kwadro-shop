<?php

namespace App\Entity;

use App\Entity\Traits\TimeStampAbleTrait;
use App\Repository\MailboxMessageRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: MailboxMessageRepository::class)]
#[ORM\Table(name: 'shop_mailbox_message')]
#[ORM\UniqueConstraint(name: 'uniq_mailbox_remote_uid', columns: ['mailbox_id', 'remote_uid'])]
#[ORM\Index(name: 'idx_mailbox_message_received', columns: ['received_at'])]
#[ORM\Index(name: 'idx_mailbox_message_notified', columns: ['is_notified', 'is_seen'])]
#[ORM\Index(name: 'idx_mailbox_message_parent', columns: ['parent_id'])]
#[ORM\Index(name: 'idx_mailbox_message_conversation', columns: ['conversation_id'])]
#[ORM\HasLifecycleCallbacks]
class MailboxMessage
{
    use TimeStampAbleTrait;

    public const FOLDER_INBOX = 'INBOX';

    public const FOLDER_SENT = 'SENT';

    public const LINK_ORDER = 'order';

    public const LINK_USER = 'user';

    /** Default after IMAP import — not yet forwarded to Finance. */
    public const FINANCE_STATUS_RECEIVED = 'received';

    /** Successfully created as a Finance operation. */
    public const FINANCE_STATUS_SENT = 'sent_to_finance';

    /** Ignored card-to-card transfer (e.g. "Переказ на мою картку"). */
    public const FINANCE_STATUS_CARD_TRANSFER = 'card_transfer';

    /** Same amount + balance already exists in Finance. */
    public const FINANCE_STATUS_DUPLICATE = 'duplicate_transaction';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: MailboxAccount::class, inversedBy: 'messages')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?MailboxAccount $mailbox = null;

    #[ORM\Column(length: 64)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 64)]
    private string $remoteUid = '';

    #[ORM\Column(length: 512, nullable: true)]
    private ?string $messageId = null;

    #[ORM\Column(length: 255)]
    private string $fromAddress = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $fromName = null;

    /** Filter group name (from account allowlist email|Group). */
    #[ORM\Column(name: 'message_group', length: 255, options: ['default' => 'General'])]
    private string $messageGroup = MailboxAccount::DEFAULT_MESSAGE_GROUP;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $toAddresses = null;

    #[ORM\Column(length: 500)]
    private string $subject = '';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $bodyPreview = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $bodyText = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $bodyHtml = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $receivedAt;

    #[ORM\Column(options: ['default' => false])]
    private bool $isSeen = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $isNotified = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $hasAttachments = false;

    /**
     * Saved attachment files metadata.
     *
     * @var list<array{name: string, stored: string, size: int, mime: string}>
     */
    #[ORM\Column(type: 'json')]
    private array $attachments = [];

    #[ORM\Column(length: 64, options: ['default' => 'INBOX'])]
    private string $folder = self::FOLDER_INBOX;

    /** Message this one replies to (inbox or sent). */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'parent_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?self $parent = null;

    /** Optional binding: order number or user id. */
    #[ORM\Column(length: 16, nullable: true)]
    private ?string $linkType = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $linkRef = null;

    /** Shared id for a reply thread. Null until the message is part of a reply pair. */
    #[ORM\Column(length: 36, nullable: true)]
    private ?string $conversationId = null;

    /** Finance forward status: received | sent_to_finance */
    #[ORM\Column(length: 32, options: ['default' => self::FINANCE_STATUS_RECEIVED])]
    private string $financeStatus = self::FINANCE_STATUS_RECEIVED;

    public function __construct()
    {
        $this->receivedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getRemoteUid(): string
    {
        return $this->remoteUid;
    }

    public function setRemoteUid(string $remoteUid): static
    {
        $this->remoteUid = trim($remoteUid);

        return $this;
    }

    public function getMessageId(): ?string
    {
        return $this->messageId;
    }

    public function setMessageId(?string $messageId): static
    {
        $this->messageId = $messageId !== null ? trim($messageId) : null;

        return $this;
    }

    public function getFromAddress(): string
    {
        return $this->fromAddress;
    }

    public function setFromAddress(string $fromAddress): static
    {
        $this->fromAddress = trim($fromAddress);

        return $this;
    }

    public function getFromName(): ?string
    {
        return $this->fromName;
    }

    public function setFromName(?string $fromName): static
    {
        $normalized = $fromName !== null ? trim($fromName) : null;
        $this->fromName = $normalized !== '' ? $normalized : null;

        return $this;
    }

    public function getMessageGroup(): string
    {
        return $this->messageGroup;
    }

    public function setMessageGroup(string $messageGroup): static
    {
        $normalized = trim($messageGroup);
        $this->messageGroup = $normalized !== '' ? mb_substr($normalized, 0, 255) : MailboxAccount::DEFAULT_MESSAGE_GROUP;

        return $this;
    }

    public function getToAddresses(): ?string
    {
        return $this->toAddresses;
    }

    public function setToAddresses(?string $toAddresses): static
    {
        $this->toAddresses = $toAddresses;

        return $this;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function setSubject(string $subject): static
    {
        $this->subject = mb_substr(trim($subject), 0, 500);

        return $this;
    }

    public function getBodyPreview(): ?string
    {
        return $this->bodyPreview;
    }

    public function setBodyPreview(?string $bodyPreview): static
    {
        $this->bodyPreview = $bodyPreview !== null
            ? mb_substr(trim($bodyPreview), 0, 500)
            : null;

        return $this;
    }

    public function getBodyText(): ?string
    {
        return $this->bodyText;
    }

    public function setBodyText(?string $bodyText): static
    {
        $this->bodyText = $bodyText;

        return $this;
    }

    public function getBodyHtml(): ?string
    {
        return $this->bodyHtml;
    }

    public function setBodyHtml(?string $bodyHtml): static
    {
        $this->bodyHtml = $bodyHtml;

        return $this;
    }

    public function getReceivedAt(): \DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function setReceivedAt(\DateTimeImmutable $receivedAt): static
    {
        $this->receivedAt = $receivedAt;

        return $this;
    }

    public function isSeen(): bool
    {
        return $this->isSeen;
    }

    public function setIsSeen(bool $isSeen): static
    {
        $this->isSeen = $isSeen;

        return $this;
    }

    public function isNotified(): bool
    {
        return $this->isNotified;
    }

    public function setIsNotified(bool $isNotified): static
    {
        $this->isNotified = $isNotified;

        return $this;
    }

    public function hasAttachments(): bool
    {
        return $this->hasAttachments;
    }

    public function setHasAttachments(bool $hasAttachments): static
    {
        $this->hasAttachments = $hasAttachments;

        return $this;
    }

    /**
     * @return list<array{name: string, stored: string, size: int, mime: string}>
     */
    public function getAttachments(): array
    {
        return $this->attachments;
    }

    /**
     * @param list<array{name: string, stored: string, size: int, mime: string}>|array<int|string, mixed> $attachments
     */
    public function setAttachments(array $attachments): static
    {
        $normalized = [];
        foreach ($attachments as $item) {
            if (!\is_array($item)) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            $stored = trim((string) ($item['stored'] ?? ''));
            if ($name === '' || $stored === '') {
                continue;
            }
            $normalized[] = [
                'name' => mb_substr($name, 0, 255),
                'stored' => mb_substr($stored, 0, 255),
                'size' => max(0, (int) ($item['size'] ?? 0)),
                'mime' => mb_substr(trim((string) ($item['mime'] ?? 'application/octet-stream')), 0, 128),
            ];
        }
        $this->attachments = array_values($normalized);
        $this->hasAttachments = $this->attachments !== [];

        return $this;
    }

    public function getFolder(): string
    {
        return $this->folder;
    }

    public function setFolder(string $folder): static
    {
        $this->folder = trim($folder) !== '' ? trim($folder) : self::FOLDER_INBOX;

        return $this;
    }

    public function getParent(): ?self
    {
        return $this->parent;
    }

    public function setParent(?self $parent): static
    {
        $this->parent = $parent;

        return $this;
    }

    public function getReplyToAddress(): string
    {
        if ($this->folder === self::FOLDER_SENT) {
            return trim((string) $this->toAddresses);
        }

        return $this->fromAddress;
    }

    public function getLinkType(): ?string
    {
        return $this->linkType;
    }

    public function setLinkType(?string $linkType): static
    {
        $normalized = $linkType !== null ? trim($linkType) : null;
        $this->linkType = $normalized !== '' ? $normalized : null;

        return $this;
    }

    public function getLinkRef(): ?string
    {
        return $this->linkRef;
    }

    public function setLinkRef(?string $linkRef): static
    {
        $normalized = $linkRef !== null ? trim($linkRef) : null;
        $this->linkRef = $normalized !== '' ? mb_substr($normalized, 0, 64) : null;

        return $this;
    }

    public function getConversationId(): ?string
    {
        return $this->conversationId;
    }

    public function setConversationId(?string $conversationId): static
    {
        $normalized = $conversationId !== null ? trim($conversationId) : null;
        $this->conversationId = $normalized !== '' ? $normalized : null;

        return $this;
    }

    public function getFinanceStatus(): string
    {
        return $this->financeStatus;
    }

    public function setFinanceStatus(string $financeStatus): static
    {
        $normalized = trim($financeStatus);
        $this->financeStatus = $normalized !== '' ? mb_substr($normalized, 0, 32) : self::FINANCE_STATUS_RECEIVED;

        return $this;
    }

    public function isFinanceReceived(): bool
    {
        return $this->financeStatus === self::FINANCE_STATUS_RECEIVED;
    }

    public function isFinanceSent(): bool
    {
        return $this->financeStatus === self::FINANCE_STATUS_SENT;
    }

    public function isFinanceCardTransfer(): bool
    {
        return $this->financeStatus === self::FINANCE_STATUS_CARD_TRANSFER;
    }

    public function isFinanceDuplicate(): bool
    {
        return $this->financeStatus === self::FINANCE_STATUS_DUPLICATE;
    }

    public function getFromDisplay(): string
    {
        if ($this->fromName !== null && $this->fromName !== '') {
            return sprintf('%s <%s>', $this->fromName, $this->fromAddress);
        }

        return $this->fromAddress;
    }

    public function __toString(): string
    {
        return $this->subject !== '' ? $this->subject : sprintf('Message #%s', $this->id ?? '?');
    }
}
