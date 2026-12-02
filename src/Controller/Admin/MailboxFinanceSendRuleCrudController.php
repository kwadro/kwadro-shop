<?php

namespace App\Controller\Admin;

use App\Entity\MailboxFinanceSendRule;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Contracts\Translation\TranslatorInterface;

class MailboxFinanceSendRuleCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return MailboxFinanceSendRule::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular($this->translator->trans('menu.link_mailbox_finance_rule_single', [], 'messages'))
            ->setEntityLabelInPlural($this->translator->trans('menu.link_mailbox_finance_rule', [], 'messages'))
            ->setDefaultSort(['id' => 'ASC'])
            ->setSearchFields(['name', 'messageGroup'])
            ->setPaginatorPageSize(30)
            ->setFormOptions(['csrf_protection' => false]);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('name', $this->translator->trans('admin.mailbox_finance_rule.name', [], 'messages'));
        yield AssociationField::new('mailbox', $this->translator->trans('admin.mailbox_finance_rule.mailbox', [], 'messages'));
        yield TextField::new('messageGroup', $this->translator->trans('admin.mailbox_finance_rule.group', [], 'messages'))
            ->setHelp($this->translator->trans('admin.mailbox_finance_rule.group_help', [], 'messages'));
        yield IntegerField::new('financeClientId', $this->translator->trans('admin.mailbox_finance_rule.client_id', [], 'messages'));
        yield IntegerField::new('financeParticipantId', $this->translator->trans('admin.mailbox_finance_rule.participant_id', [], 'messages'));
        yield IntegerField::new('financeAccountId', $this->translator->trans('admin.mailbox_finance_rule.account_id', [], 'messages'))
            ->setHelp($this->translator->trans('admin.mailbox_finance_rule.account_id_help', [], 'messages'));
        yield IntegerField::new('financeCategoryId', $this->translator->trans('admin.mailbox_finance_rule.category_id', [], 'messages'))
            ->setHelp($this->translator->trans('admin.mailbox_finance_rule.category_id_help', [], 'messages'))
            ->hideOnIndex();
        yield ChoiceField::new('operationType', $this->translator->trans('admin.mailbox_finance_rule.type', [], 'messages'))
            ->setChoices([
                'Expense' => MailboxFinanceSendRule::TYPE_EXPENSE,
                'Income' => MailboxFinanceSendRule::TYPE_INCOME,
            ]);
        yield TextField::new('currency', $this->translator->trans('admin.mailbox_finance_rule.currency', [], 'messages'));
        yield BooleanField::new('isActive', $this->translator->trans('admin.mailbox_finance_rule.is_active', [], 'messages'));
    }
}
