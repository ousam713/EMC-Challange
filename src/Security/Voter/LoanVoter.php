<?php

namespace App\Security\Voter;

use App\Entity\Loan;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class LoanVoter extends Voter
{
    public const VIEW = 'LOAN_VIEW';
    public const RENEW = 'LOAN_RENEW';
    public const RETURN = 'LOAN_RETURN';

    public function __construct(private readonly Security $security)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Loan
            && \in_array($attribute, [self::VIEW, self::RENEW, self::RETURN], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        /** @var Loan $loan */
        $loan = $subject;
        $isOwner = $loan->getClient() === $user;
        $isStaff = $this->security->isGranted('ROLE_LIBRARIAN');

        return match ($attribute) {
            self::VIEW => $isOwner || $isStaff,
            self::RENEW => $isOwner || $isStaff,
            self::RETURN => $isStaff,
            default => false,
        };
    }
}
