<?php

namespace App\Command;

use App\Repository\LoanRepository;
use App\Service\LoanService;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:loans:mark-overdue', description: 'Marque les prêts en retard et crée les pénalités.')]
class MarkOverdueLoansCommand extends Command
{
    public function __construct(
        private readonly LoanRepository $loanRepository,
        private readonly LoanService $loanService,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Affiche les prêts concernés sans rien modifier.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $loans = $this->loanRepository->findActiveDueBefore($this->clock->now());

        foreach ($loans as $loan) {
            if ($dryRun) {
                $io->writeln(sprintf('Prêt #%d en retard depuis le %s', $loan->getId(), $loan->getDueAt()->format('d/m/Y')));
                continue;
            }

            $this->loanService->markOverdue($loan);
        }

        $io->success(sprintf('%d prêt(s) traité(s).', \count($loans)));

        return Command::SUCCESS;
    }
}
