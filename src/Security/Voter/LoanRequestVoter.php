<?php

namespace App\Security\Voter;

use App\Entity\LoanRequest;
use App\Entity\User;
use App\Enum\RequestStatus;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class LoanRequestVoter extends Voter
{
    public const VIEW = 'LOAN_REQUEST_VIEW';
    public const CANCEL = 'LOAN_REQUEST_CANCEL';
    public const PROCESS = 'LOAN_REQUEST_PROCESS';

    public function __construct(private readonly Security $security)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof LoanRequest
            && \in_array($attribute, [self::VIEW, self::CANCEL, self::PROCESS], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        /** @var LoanRequest $request */
        $request = $subject;
        $isOwner = $request->getClient() === $user;
        $isStaff = $this->security->isGranted('ROLE_LIBRARIAN');

        return match ($attribute) {
            self::VIEW => $isOwner || $isStaff,
            self::CANCEL => ($isOwner && RequestStatus::PENDING === $request->getStatus())
                || ($isStaff && \in_array($request->getStatus(), [RequestStatus::PENDING, RequestStatus::APPROVED], true)),
            self::PROCESS => $isStaff && \in_array($request->getStatus(), [RequestStatus::PENDING, RequestStatus::APPROVED], true),
            default => false,
        };
    }
}
