<?php

declare(strict_types=1);

namespace App\Controller;

use ApiPlatform\Metadata\UrlGeneratorInterface;
use App\Dto\FileMarkerDto;
use App\Entity\Type\CategoryType;
use App\Entity\Type\GenderType;
use App\Handler\VopisDetailedHandler;
use App\Service\ExpeditionSaveService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ImportVopisDetailedController extends AbstractController
{
    private const int EXPEDITION_ID = 853; // 3
    private const string FILENAME = '../var/data/vopis_detailed/vit_koz.csv';

    public function __construct(
        private readonly VopisDetailedHandler $handler,
        private readonly ExpeditionSaveService $expeditionSaveService,
    ) {
    }

    #[Route('/import/vopis_detailed/check', name: 'app_import_vopis_detailed_check')]
    public function check(): Response
    {
        $subjects = $this->handler->checkFile(self::FILENAME);

        $data = [];
        $data['file'] = self::FILENAME;
        $data['errors_type'] = [];
        $data['errors_location'] = [];
        $data['errors_date'] = [];
        $data['errors_time'] = [];
        $data['empty_dance'] = [];
        foreach ($subjects as $subject) {
            foreach ($subject->files as $file) {
                foreach ($file->markers as $marker) {
                    if (null === $marker->category) {
                        $data['errors_type'][] = $marker;
                    }
                    if (
                        in_array($marker->category, CategoryType::TYPES_WITH_DANCES)
                        && empty($marker->dance)
                    ) {
                        $data['empty_dance'][] = $marker;
                    }
                    if (null === $marker->geoPoint) {
                        $data['errors_location'][] = $marker->place;
                    }
                    if (null === $marker->dateAction && !isset($marker->others[FileMarkerDto::OTHER_RECORD])) {
                        $data['errors_date'][] = $marker;
                    }
                    if (
                        (null !== $marker->timeFrom && !str_contains($marker->timeFrom, ':'))
                        || (null !== $marker->timeTo && !str_contains($marker->timeTo, ':'))
                    ) {
                        $data['errors_time'][] = $marker;
                    }
                }
            }
        }
        $data['errors_location'] = array_unique($data['errors_location']);

        $organizations = [];
        $informants = [];
        $this->handler->detectOrganizationsAndInformants($subjects, $organizations, $informants);
        $data['organizations'] = $organizations;
        $data['informants'] = $informants;

        $data['errors_gender'] = [];
        foreach ($informants as $informant) {
            if (GenderType::UNKNOWN === $informant->gender) {
                $data['errors_gender'][] = $informant;
            }
        }

        $reportsData = $this->handler->createReportsData($subjects);
        $data['reports'] = $reportsData;

        $data['subjects'] = $subjects;
        $data['link'] = $this->generateUrl('app_import_vopis_detailed_save', [], UrlGeneratorInterface::ABS_URL);

        $data += $this->expeditionSaveService->getLastIds();

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }

    #[Route('/import/vopis_detailed/save', name: 'app_import_vopis_detailed_save')]
    public function save(): Response
    {
        try {
            $subjects = $this->handler->checkFile(self::FILENAME);
        } catch (\Exception $exception) {
            return new Response($exception->getMessage(), Response::HTTP_NOT_FOUND);
        }

        $reports = $this->handler->saveSubjects(self::EXPEDITION_ID, $subjects);

        return $this->render('import/show.json.result.html.twig', [
            'data' => $reports,
        ]);
    }
}
