<?php

namespace App\Entity;

use App\Repository\InscriptionsCNRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: InscriptionsCNRepository::class)]
class InscriptionsCN
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $nom = null;

    #[ORM\Column(length: 255)]
    private ?string $prenom = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $qualite = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $ipAdress = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $personnes = [];

    #[ORM\Column(nullable: true)]
    private ?\DateTime $createdAt = null;

    #[ORM\Column(nullable: true)]
    private ?bool $expo = null;

    #[ORM\Column(nullable: true)]
    private ?bool $conf = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): static
    {
        $this->prenom = $prenom;

        return $this;
    }

    public function getQualite(): ?string
    {
        return $this->qualite;
    }

    public function setQualite(?string $qualite): static
    {
        $this->qualite = $qualite;

        return $this;
    }

    public function getIpAdress(): ?string
    {
        return $this->ipAdress;
    }

    public function setIpAdress(?string $ipAdress): static
    {
        $this->ipAdress = $ipAdress;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    /**
     * @return array<int, array{nom: string, prenom: string, presentexpo: bool, presentconf: bool, expo?: bool, conf?: bool}>
     */
    public function getPersonnes(): array
    {
        return self::normaliserPersonnes($this->personnes ?? []);
    }

    /**
     * @param array<int, array{nom: string, prenom: string, presentexpo?: bool, presentconf?: bool, expo?: bool, conf?: bool}> $personnes
     */
    public function setPersonnes(array $personnes): static
    {
        $this->personnes = self::normaliserPersonnes($personnes);

        return $this;
    }

    private static function normaliserPersonnes(array $personnes): array
    {
        return array_map(static function (array $personne): array {
            unset($personne['present']);

            return $personne + ['presentexpo' => false, 'presentconf' => false];
        }, $personnes);
    }

    public function getCreatedAt(): ?\DateTime
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?\DateTime $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function isExpo(): ?bool
    {
        return $this->expo;
    }

    public function setExpo(?bool $expo): static
    {
        $this->expo = $expo;

        return $this;
    }

    public function isConf(): ?bool
    {
        return $this->conf;
    }

    public function setConf(?bool $conf): static
    {
        $this->conf = $conf;

        return $this;
    }
}
