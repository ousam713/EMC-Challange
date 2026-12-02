<?php

namespace App\Controller\Admin;

use App\Repository\LibraryRepository;
use App\Service\StatisticsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class StatisticsController extends AbstractController
{
    #[Route('/admin/statistics', name: 'admin_statistics', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function index(Request $request, StatisticsService $statisticsService, LibraryRepository $libraryRepository): Response
    {
        $library = $libraryRepository->find((int) filter_var($request->query->get('library', 0), FILTER_VALIDATE_INT));

        $from = $this->parseDate((string) $request->query->get('from', ''), new \DateTimeImmutable('-1 year'));
        $to = $this->parseDate((string) $request->query->get('to', ''), new \DateTimeImmutable('+1 day'));

        return $this->render('admin/statistics/index.html.twig', [
            'libraries' => $libraryRepository->findActive(),
            'libraryId' => $library?->getId() ?? 0,
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'period' => $statisticsService->period($from, $to, $library),
            'mostBorrowed' => $statisticsService->mostBorrowed($from, $to, $library, 10),
            'rotation' => $statisticsService->rotationByEdition($from, $to, $library, 10),
            'neverBorrowed' => $statisticsService->neverBorrowed($library, 20),
            'activity' => $statisticsService->activityByLibrary($from, $to),
        ]);
    }

    private function parseDate(string $value, \DateTimeImmutable $fallback): \DateTimeImmutable
    {
        if ('' === $value) {
            return $fallback;
        }

        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);

        return false !== $date ? $date->setTime(0, 0) : $fallback;
    }
}
