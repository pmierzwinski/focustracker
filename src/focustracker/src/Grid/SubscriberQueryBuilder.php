<?php

namespace PrestaShop\Module\FocusTracker\Grid;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Query\AbstractDoctrineQueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;

/**
 * where the grid rows come from. DBAL (doctrine's database layer, without entities) -
 * a grid needs joins and computed columns, which is plain SQL, not objects.
 *
 * database access in this module, side by side:
 *   Db / DbQuery         - legacy, everywhere (FocusTracker, FocusTrackerCampaign)
 *   DBAL QueryBuilder     - symfony side, for SQL-shaped reads (this class, PurgeStatsCommand)
 *   Doctrine ORM entities - symfony side, for working with objects (SubscriberController::deleteAction)
 *
 * the grid needs two queries: one for the page of rows, one for the total count (pagination).
 */
class SubscriberQueryBuilder extends AbstractDoctrineQueryBuilder
{
    /** @var int */
    private $idShop;

    public function __construct(Connection $connection, $dbPrefix, $idShop)
    {
        parent::__construct($connection, $dbPrefix);
        $this->idShop = (int) $idShop;
    }

    public function getSearchQueryBuilder(SearchCriteriaInterface $searchCriteria)
    {
        $qb = $this->getBaseQuery($searchCriteria->getFilters())
            ->select('s.id_focustracker_subscriber, s.email, s.converted, s.date_add')
            ->addSelect('c.name AS campaign, cr.code AS voucher, s.id_customer IS NOT NULL AS is_customer')
            ->orderBy($this->getOrderBy($searchCriteria->getOrderBy()), $searchCriteria->getOrderWay() === 'asc' ? 'ASC' : 'DESC');

        if ($searchCriteria->getLimit()) {
            $qb->setFirstResult($searchCriteria->getOffset())->setMaxResults($searchCriteria->getLimit());
        }

        return $qb;
    }

    public function getCountQueryBuilder(SearchCriteriaInterface $searchCriteria)
    {
        return $this->getBaseQuery($searchCriteria->getFilters())->select('COUNT(s.id_focustracker_subscriber)');
    }

    /** values always go through setParameter() - DBAL escapes them, no string concatenation */
    private function getBaseQuery(array $filters)
    {
        $qb = $this->connection->createQueryBuilder()
            ->from($this->dbPrefix . 'focustracker_subscriber', 's')
            ->leftJoin('s', $this->dbPrefix . 'focustracker_campaign', 'c', 'c.id_focustracker_campaign = s.id_focustracker_campaign')
            ->leftJoin('s', $this->dbPrefix . 'cart_rule', 'cr', 'cr.id_cart_rule = s.id_cart_rule')
            ->where('s.id_shop = :id_shop')
            ->setParameter('id_shop', $this->idShop);

        foreach ($filters as $name => $value) {
            if ($value === '' || $value === null) {
                continue;
            }
            switch ($name) {
                case 'id_focustracker_subscriber':
                    $qb->andWhere('s.id_focustracker_subscriber = :id')->setParameter('id', (int) $value);
                    break;
                case 'email':
                    $qb->andWhere('s.email LIKE :email')->setParameter('email', '%' . $value . '%');
                    break;
                case 'campaign':
                    $qb->andWhere('c.name LIKE :campaign')->setParameter('campaign', '%' . $value . '%');
                    break;
                case 'converted':
                    $qb->andWhere('s.converted = :converted')->setParameter('converted', (int) $value);
                    break;
            }
        }

        return $qb;
    }

    /** sorting comes from the url - only known columns are allowed */
    private function getOrderBy($orderBy)
    {
        $allowed = [
            'id_focustracker_subscriber' => 's.id_focustracker_subscriber',
            'email' => 's.email',
            'campaign' => 'c.name',
            'converted' => 's.converted',
            'date_add' => 's.date_add',
        ];

        return isset($allowed[$orderBy]) ? $allowed[$orderBy] : 's.date_add';
    }
}
