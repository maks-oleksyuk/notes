<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\OAuthProvider;
use App\Repository\UserIdentityRepository;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UserIdentityRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_USER_IDENTITY_USER_PROVIDER', fields: ['user', 'provider'])]
final class UserIdentity
{
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: ReferentialAction::CASCADE->value)]
        public User $user,
        #[ORM\Id]
        #[ORM\Column(length: 20, enumType: OAuthProvider::class)]
        public OAuthProvider $provider,
        #[ORM\Id]
        #[ORM\Column(length: 191)]
        public string $providerUserId,
    ) {
    }
}
