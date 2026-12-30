<?php

namespace MichaelKaefer\AdminGeneratorBundle\Tests\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;
use MichaelKaefer\Table\Attribute\AsTableType;

#[ORM\Entity]
#[AsTableType]
class Skill
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 255)]
    public string $name = '';

    public function __toString(): string
    {
        return $this->name;
    }
}
