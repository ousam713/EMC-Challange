<?php

namespace App\Command;

use App\Repository\ReservationRepository;
use App\Service\ReservationService;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:reservations:expire', description: 'Expire les réservations prêtes non retirées.')]
class ExpireReservationsCommand extends Command
{
    public function __construct(
        private readonly ReservationRepository $reservationRepository,
        private readonly ReservationService $reservationService,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Affiche les réservations concernées sans rien modifier.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $reservations = $this->reservationRepository->findExpiredReady($this->clock->now());

        foreach ($reservations as $reservation) {
            if ($dryRun) {
                $io->writeln(sprintf('Réservation #%d expirée le %s', $reservation->getId(), $reservation->getReadyUntil()?->format('d/m/Y')));
                continue;
            }

            $this->reservationService->expire($reservation);
        }

        $io->success(sprintf('%d réservation(s) traitée(s).', \count($reservations)));

        return Command::SUCCESS;
    }
}
