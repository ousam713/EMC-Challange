<?php

namespace App\Security\Voter;

use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\ReservationStatus;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class ReservationVoter extends Voter
{
    public const VIEW = 'RESERVATION_VIEW';
    public const CANCEL = 'RESERVATION_CANCEL';

    public function __construct(private readonly Security $security)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Reservation
            && \in_array($attribute, [self::VIEW, self::CANCEL], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        /** @var Reservation $reservation */
        $reservation = $subject;
        $isOwner = $reservation->getClient() === $user;
        $isStaff = $this->security->isGranted('ROLE_LIBRARIAN');
        $active = \in_array($reservation->getStatus(), [ReservationStatus::WAITING, ReservationStatus::READY], true);

        return match ($attribute) {
            self::VIEW => $isOwner || $isStaff,
            self::CANCEL => $active && ($isOwner || $isStaff),
            default => false,
        };
    }
}
