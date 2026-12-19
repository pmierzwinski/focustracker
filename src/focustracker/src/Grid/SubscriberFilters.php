<?php

namespace PrestaShop\Module\FocusTracker\Grid;

use PrestaShop\PrestaShop\Core\Search\Filters;

/**
 * default sorting and page size of the grid.
 * a controller action asking for this class as an argument (listAction(SubscriberFilters $filters))
 * gets it filled by presta from the url or from the filters the employee used last time
 * (saved in ps_admin_filter under the filter id). nothing to do in the controller.
 */
class SubscriberFilters extends Filters
{
    protected $filterId = SubscriberGridDefinitionFactory::GRID_ID;

    public static function getDefaults()
    {
        return [
            'limit' => 20,
            'offset' => 0,
            'orderBy' => 'date_add',
            'sortOrder' => 'desc',
            'filters' => [],
        ];
    }
}
