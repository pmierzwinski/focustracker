<?php

namespace PrestaShop\Module\FocusTracker\Grid;

use PrestaShop\PrestaShop\Core\Grid\Action\Bulk\BulkActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\GridActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\Row\RowActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\Type\SimpleGridAction;
use PrestaShop\PrestaShop\Core\Grid\Column\ColumnCollection;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\BooleanColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\ActionColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\BulkActionColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\DateTimeColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\DataColumn;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\AbstractFilterableGridDefinitionFactory;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\BulkDeleteActionTrait;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\DeleteActionTrait;
use PrestaShop\PrestaShop\Core\Grid\Filter\Filter;
use PrestaShop\PrestaShop\Core\Grid\Filter\FilterCollection;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use PrestaShopBundle\Form\Admin\Type\SearchAndResetType;
use PrestaShopBundle\Form\Admin\Type\YesAndNoChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;

/**
 * the grid is the symfony admin list (counterpart of HelperList in AdminFocusTrackerCampaignsController).
 * it is split into parts, each a service in config/services.yml:
 *   definition (this class)  - WHAT the list shows: columns, filters, row and bulk actions
 *   query builder            - WHERE the data comes from: SubscriberQueryBuilder (DBAL)
 *   data factory + grid factory (core classes) - glue: run the query for the current filters, build the grid
 *   controller + twig        - render it; js in the twig turns on sorting, filters, actions
 * more pieces than HelperList, but each can be changed or reused alone, and every grid fires
 * hooks (action<GridId>GridDefinitionModifier, ...QueryBuilderModifier) so other modules can add columns.
 */
class SubscriberGridDefinitionFactory extends AbstractFilterableGridDefinitionFactory
{
    use DeleteActionTrait;
    use BulkDeleteActionTrait;

    /** grid id: used in html ids, in js (new Grid('focustracker_subscriber')) and as the key of saved filters */
    const GRID_ID = 'focustracker_subscriber';

    /** @var string */
    private $resetSearchUrl;

    /** @var string */
    private $redirectionUrl;

    public function __construct(HookDispatcherInterface $hookDispatcher, $resetSearchUrl, $redirectionUrl)
    {
        parent::__construct($hookDispatcher);
        $this->resetSearchUrl = $resetSearchUrl;
        $this->redirectionUrl = $redirectionUrl;
    }

    protected function getId()
    {
        return self::GRID_ID;
    }

    protected function getName()
    {
        return $this->trans('Subscribers', [], 'Modules.Focustracker.Admin');
    }

    /** each column reads a field of the rows returned by the query builder */
    protected function getColumns()
    {
        return (new ColumnCollection())
            ->add((new BulkActionColumn('bulk'))->setOptions(['bulk_field' => 'id_focustracker_subscriber']))
            ->add((new DataColumn('id_focustracker_subscriber'))->setName($this->trans('ID', [], 'Admin.Global'))->setOptions(['field' => 'id_focustracker_subscriber']))
            ->add((new DataColumn('email'))->setName($this->trans('Email', [], 'Admin.Global'))->setOptions(['field' => 'email']))
            ->add((new DataColumn('campaign'))->setName($this->trans('Campaign', [], 'Modules.Focustracker.Admin'))->setOptions(['field' => 'campaign']))
            ->add((new DataColumn('voucher'))->setName($this->trans('Voucher', [], 'Modules.Focustracker.Admin'))->setOptions(['field' => 'voucher']))
            ->add((new BooleanColumn('is_customer'))->setName($this->trans('Customer', [], 'Admin.Global'))->setOptions([
                'field' => 'is_customer',
                'true_name' => $this->trans('Yes', [], 'Admin.Global'),
                'false_name' => $this->trans('No', [], 'Admin.Global'),
            ]))
            ->add((new BooleanColumn('converted'))->setName($this->trans('Ordered', [], 'Modules.Focustracker.Admin'))->setOptions([
                'field' => 'converted',
                'true_name' => $this->trans('Yes', [], 'Admin.Global'),
                'false_name' => $this->trans('No', [], 'Admin.Global'),
            ]))
            ->add((new DateTimeColumn('date_add'))->setName($this->trans('Date', [], 'Admin.Global'))->setOptions(['field' => 'date_add']))
            ->add((new ActionColumn('actions'))->setName($this->trans('Actions', [], 'Admin.Global'))->setOptions([
                'actions' => (new RowActionCollection())
                    // DeleteActionTrait: a row button that POSTs to the route with the row id, after a confirm modal
                    ->add($this->buildDeleteAction('focustracker_subscriber_delete', 'subscriberId', 'id_focustracker_subscriber')),
            ]));
    }

    /** filter inputs above the columns; their values reach the query builder as $searchCriteria->getFilters() */
    protected function getFilters()
    {
        return (new FilterCollection())
            ->add((new Filter('id_focustracker_subscriber', TextType::class))->setTypeOptions(['required' => false])->setAssociatedColumn('id_focustracker_subscriber'))
            ->add((new Filter('email', TextType::class))->setTypeOptions(['required' => false])->setAssociatedColumn('email'))
            ->add((new Filter('campaign', TextType::class))->setTypeOptions(['required' => false])->setAssociatedColumn('campaign'))
            ->add((new Filter('converted', YesAndNoChoiceType::class))->setAssociatedColumn('converted'))
            ->add((new Filter('actions', SearchAndResetType::class))->setTypeOptions([
                'attr' => ['data-url' => $this->resetSearchUrl, 'data-redirect' => $this->redirectionUrl],
            ])->setAssociatedColumn('actions'));
    }

    protected function getBulkActions()
    {
        return (new BulkActionCollection())
            ->add($this->buildBulkDeleteAction('focustracker_subscriber_bulk_delete'));
    }

    /** the small menu at the top right of the grid; these two are handled by core js extensions */
    protected function getGridActions()
    {
        return (new GridActionCollection())
            ->add((new SimpleGridAction('common_refresh_list'))->setName($this->trans('Refresh list', [], 'Admin.Advparameters.Feature'))->setIcon('refresh'))
            ->add((new SimpleGridAction('common_show_query'))->setName($this->trans('Show SQL query', [], 'Admin.Actions'))->setIcon('code'));
    }
}
