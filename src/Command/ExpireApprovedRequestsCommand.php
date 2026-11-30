<?php

namespace App\Command;

use App\Repository\LoanRequestRepository;
use App\Service\LoanRequestService;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:requests:expire-approvals', description: 'Libère les demandes approuvées non retirées.')]
class ExpireApprovedRequestsCommand extends Command
{
    public function __construct(
        private readonly LoanRequestRepository $loanRequestRepository,
        private readonly LoanRequestService $loanRequestService,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Affiche les demandes concernées sans rien modifier.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $requests = $this->loanRequestRepository->findApprovedExpired($this->clock->now());

        foreach ($requests as $request) {
            if ($dryRun) {
                $io->writeln(sprintf('Demande #%d expirée le %s', $request->getId(), $request->getPickupExpiresAt()?->format('d/m/Y')));
                continue;
            }

            $this->loanRequestService->expireApproval($request);
        }

        $io->success(sprintf('%d demande(s) traitée(s).', \count($requests)));

        return Command::SUCCESS;
    }
}
