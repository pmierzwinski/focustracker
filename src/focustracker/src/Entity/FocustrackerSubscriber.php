<?php

namespace PrestaShop\Module\FocusTracker\Entity;

use DateTime;
use Doctrine\ORM\Mapping as ORM;

/**
 * a subscriber: an email left in a popup.
 *
 * mapping a table, way 2 of 2: a Doctrine entity (symfony). the counterpart of the ObjectModel
 * in classes/FocusTrackerCampaign.php. the mapping is in annotations, an object is a plain php class
 * (no save() on itself) - the entity manager loads and writes it: $em->find(), $em->remove(), $em->flush().
 *
 * presta finds module entities by convention: an active module with src/Entity/ and a namespace
 * gets its entities registered in doctrine (ModulesDoctrineCompilerPass). no config needed.
 *
 * table name: presta's naming strategy turns the class name into snake case and adds the prefix,
 * FocustrackerSubscriber -> ps_focustracker_subscriber. that's why the class has this unusual name.
 * columns too: idShop -> id_shop; only names that don't follow the rule are given explicitly.
 *
 * limit of 1.7: doctrine works only where symfony runs - admin pages and bin/console. the front office
 * writes this table with Db (FocusTracker::subscribe()), the admin reads it with doctrine and DBAL (the grid).
 *
 * @ORM\Table()
 * @ORM\Entity()
 */
class FocustrackerSubscriber
{
    /**
     * @ORM\Id
     * @ORM\Column(name="id_focustracker_subscriber", type="integer")
     * @ORM\GeneratedValue(strategy="AUTO")
     *
     * @var int
     */
    private $id;

    /**
     * @ORM\Column(type="string", length=255)
     *
     * @var string
     */
    private $email;

    /**
     * @ORM\Column(name="id_focustracker_campaign", type="integer")
     *
     * @var int
     */
    private $idCampaign;

    /**
     * @ORM\Column(type="integer")
     *
     * @var int
     */
    private $idShop;

    /**
     * @ORM\Column(type="integer")
     *
     * @var int
     */
    private $idLang;

    /**
     * @ORM\Column(type="integer", nullable=true)
     *
     * @var int|null
     */
    private $idCustomer;

    /**
     * @ORM\Column(type="integer", nullable=true)
     *
     * @var int|null
     */
    private $idCartRule;

    /**
     * @ORM\Column(type="boolean")
     *
     * @var bool
     */
    private $converted = false;

    /**
     * @ORM\Column(type="datetime")
     *
     * @var DateTime
     */
    private $dateAdd;

    public function getId()
    {
        return $this->id;
    }

    public function getEmail()
    {
        return $this->email;
    }

    public function getIdCampaign()
    {
        return $this->idCampaign;
    }

    public function getIdShop()
    {
        return $this->idShop;
    }

    public function getIdCustomer()
    {
        return $this->idCustomer;
    }

    public function getIdCartRule()
    {
        return $this->idCartRule;
    }

    public function isConverted()
    {
        return $this->converted;
    }

    public function getDateAdd()
    {
        return $this->dateAdd;
    }
}
