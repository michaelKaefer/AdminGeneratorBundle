<?php

namespace MichaelKaefer\AdminGeneratorBundle\Tests\Fixture\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use MichaelKaefer\AdminGeneratorBundle\Tests\Fixture\Enum\Level;

#[ORM\Entity]
class Team
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 255)]
    public string $name = '';

    #[ORM\Column]
    public bool $active = false;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    public string $budget = '0';

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public ?\DateTimeImmutable $foundedOn = null;

    #[ORM\Column]
    public ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(enumType: Level::class)]
    public Level $level = Level::Junior;

    #[ORM\Column(type: Types::JSON)]
    public array $settings = [];

    #[ORM\ManyToOne]
    public ?Developer $lead = null;

    /**
     * @var Collection<int, Developer>
     */
    #[ORM\ManyToMany(targetEntity: Developer::class)]
    public Collection $members;

    /**
     * @var Collection<int, Skill>
     */
    #[ORM\ManyToMany(targetEntity: Skill::class)]
    public Collection $skills;

    public function __construct()
    {
        $this->members = new ArrayCollection();
        $this->skills = new ArrayCollection();
    }
}
