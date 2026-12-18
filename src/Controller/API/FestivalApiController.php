<?php

namespace App\Controller\API;

use App\Repository\FestivalRepository;
use App\Repository\StageRepository;
use App\Repository\TimeSlotRepository;
use App\Repository\BandRepository;
use App\Repository\SigningPointRepository;
use App\Repository\AutographSessionRepository;
use App\Services\SerializerService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class FestivalApiController extends AbstractController
{
    #[Route('/api/festivals', name: 'festival-list', methods: ['GET'])]
    public function listFestivals(FestivalRepository $festivalRepository): JsonResponse
    {
        $festivals = [];
        foreach ($festivalRepository->findAll() as $festival) {
            $festivals[] = [
                'id' => $festival->getId(),
                'name' => $festival->getName(),
                'slug' => $festival->getSlug(),
                'startDate' => $festival->getStartDate()?->format('Y-m-d'),
                'endDate' => $festival->getEndDate()?->format('Y-m-d'),
            ];
        }

        return new JsonResponse($festivals);
    }

    #[Route('/api/festivals/{festivalSlug}/{bandSlug}', name: 'festival-band', methods: ['GET'])]
    public function listFestivalBand(BandRepository $bandRepository, string $bandSlug, string $festivalSlug, Request $request): JsonResponse
    {
        $serializer = new SerializerService();
        $festivalBand = $bandRepository->findOneBy(['slug' => $bandSlug]);
        if ($festivalBand === null) {
            return new JsonResponse(['error' => sprintf('Band "%s" not found.', $bandSlug)], Response::HTTP_NOT_FOUND);
        }
        $fesivalBandTimeSlot = $festivalBand->getTimeSlots() ?? [];

        $bandArray['band'] = [
          'id' => $festivalBand->getId(),
          'name' => $festivalBand->getName(),
          'genre' => $festivalBand->getGenre(),
          'logo' => $request->getSchemeAndHttpHost() . '/images/band/logos/' . $festivalBand->getLogo(),
          'image' => $request->getSchemeAndHttpHost() . '/images/band/images/' . $festivalBand->getImage(),
          'instagram' => $festivalBand->getInstagram(),
          'spotify' => $festivalBand->getSpotify(),
          'appleMusic' => $festivalBand->getAppleMusic(),
          'bandcamp' => $festivalBand->getBandcamp(),
          'description' => [
            'de' => $festivalBand->getDescriptionDe(),
            'en' => $festivalBand->getDescriptionEn(),
          ],
        ];

        // The band may be confirmed for the festival without a stage/time yet
        // (no time slot) — in that case startTime/endTime/stage are null.
        $bandTimeSlot = null;
        foreach ($fesivalBandTimeSlot as $timeslot) {
          if ($timeslot->getFestival()?->getSlug() === $festivalSlug) {
            $bandTimeSlot = $timeslot;
            break;
          }
        }

        $bandArray['startTime'] = $bandTimeSlot?->getStartTime();
        $bandArray['endTime'] = $bandTimeSlot?->getEndTime();
        $bandArray['stage'] = $bandTimeSlot?->getStage()?->getName();

        $bandArray['autographs'] = [];
        foreach ($festivalBand->getAutographSessions() as $session) {
            if ($session->getFestival()?->getSlug() !== $festivalSlug) {
                continue;
            }
            $bandArray['autographs'][] = [
                'startTime' => $session->getStartTime(),
                'endTime' => $session->getEndTime(),
                'signingPoint' => $session->getSigningPoint()?->getName(),
                'signingPointSlug' => $session->getSigningPoint()?->getSlug(),
                'location' => $session->getSigningPoint()?->getLocation(),
            ];
        }

        return JsonResponse::fromJsonString($serializer->serializeCircularReferenceJson($bandArray));
    }

    #[Route('/api/festivals/{festivalSlug}/bands', name: 'festival-bands', methods: ['GET'], priority: 1)]
    public function listFestivalBands(FestivalRepository $festivalRepository, string $festivalSlug, Request $request): JsonResponse
    {
        $serializer = new SerializerService();
        $festivalEntity = $festivalRepository->findOneBy(['slug' => $festivalSlug]);

        $bands = [];
        foreach ($festivalEntity->getBands() as $band) {
            $bands[] = [
                'id' => $band->getId(),
                'name' => $band->getName(),
                'slug' => $band->getSlug(),
                'genre' => $band->getGenre(),
                'logo' => $request->getSchemeAndHttpHost() . '/images/band/logos/' . $band->getLogo(),
                'image' => $request->getSchemeAndHttpHost() . '/images/band/images/' . $band->getImage(),
                'instagram' => $band->getInstagram(),
                'spotify' => $band->getSpotify(),
                'appleMusic' => $band->getAppleMusic(),
                'bandcamp' => $band->getBandcamp(),
                'description' => [
                    'de' => $band->getDescriptionDe(),
                    'en' => $band->getDescriptionEn(),
                ],
            ];
        }

        return JsonResponse::fromJsonString($serializer->serializeCircularReferenceJson($bands));
    }

    #[Route('/api/festivals/{festivalSlug}/stages', name: 'festival-stages', priority: 1)]
    public function listFestivalStages(FestivalRepository $festivalRepository, string $festivalSlug): JsonResponse
    {
        $festivalEntity = $festivalRepository->findOneBy(['slug' => $festivalSlug]);

        $stages = [];
        foreach ($festivalEntity?->getStages() ?? [] as $stage) {
            $stages[] = [
                'id' => $stage->getId(),
                'name' => $stage->getName(),
                'slug' => $stage->getSlug(),
                'location' => $stage->getLocation(),
            ];
        }

        return new JsonResponse($stages);
    }

    #[Route('/api/festivals/{festivalSlug}/stages/{stageSlug}', name: 'festival-stages-info')]
    public function listFestivalStagesInfo(FestivalRepository $festivalRepository, StageRepository $stageRepository, string $festivalSlug, string $stageSlug): JsonResponse
    {
        $festivalEntity = $festivalRepository->findOneBy(['slug' => $festivalSlug]);

        $stages = [];
        foreach ($stageRepository->findBy(['slug' => $stageSlug, 'festival' => $festivalEntity]) as $stage) {
            $stages[] = [
                'id' => $stage->getId(),
                'name' => $stage->getName(),
                'slug' => $stage->getSlug(),
                'location' => $stage->getLocation(),
            ];
        }

        return new JsonResponse($stages);
    }

    #[Route('/api/festivals/{festivalSlug}/stages/{stageSlug}/timeslots', name: 'festival-stages-timeslots', methods: ['GET'])]
    public function listFestivalStagesTimeSlots(FestivalRepository $festivalRepository, StageRepository $stageRepository, TimeSlotRepository $timeSlotRepository, string $festivalSlug, string $stageSlug): JsonResponse
    {
        $serializer = new SerializerService();
        $festivals = $festivalRepository->findOneBy(['slug' => $festivalSlug]);

        $stage = $stageRepository->findBy(['slug' => $stageSlug, 'festival' => $festivals]);
        $timeSlots = $timeSlotRepository->findBy(['stage' => $stage], ['startTime' => 'ASC']);

        $timeSlotArray = [];

        foreach($timeSlots as $timeslot) {
        $timeSlotArray[] = ['startTime' => $timeslot->getStartTime(),
        'endTime' => $timeslot->getEndTime(),
        'band' => $timeslot->getBand()->getName(),
        'bandSlug' => $timeslot->getBand()->getSlug(),
        'bandId' => $timeslot->getBand()->getId(),
        'stage' => $timeslot->getStage()->getName(),
        'stageSlug' => $timeslot->getStage()->getSlug()];
        };

        return JsonResponse::fromJsonString($serializer->serializeCircularReferenceJson($timeSlotArray));
    }

    #[Route('/api/festivals/{festivalSlug}/stages/{stageSlug}/upnext', name: 'festival-stages-upnext')]
    public function listFestivalStagesUpNext(FestivalRepository $festivalRepository, StageRepository $stageRepository, TimeSlotRepository $timeSlotRepository, string $festivalSlug, string $stageSlug): JsonResponse
    {
        $serializer = new SerializerService();
//        $festivals = $festivalRepository->findOneBy(['slug' => $festivalSlug]);

        date_default_timezone_set('Europe/Berlin');

        $dateNow = date('Y-m-d H:i:00', time());

//        $stage = $stageRepository->findBy(['slug' => $stageSlug, 'festival' => $festivals]);
        $timeSlot = $timeSlotRepository->findNextTimeSlots($dateNow);

        $upNext = [];

        if ($timeSlot !== null) {
            $upNext[] = [
                'startTime' => $timeSlot->getStartTime()->format('H:i:s d.m.Y '),
                'band' => $timeSlot->getBand()->getName(),
                'stage' => $timeSlot->getStage()->getName(),
            ];
        }

        return JsonResponse::fromJsonString($serializer->serializeCircularReferenceJson($upNext));
    }

    #[Route('/api/festivals/{festivalSlug}/signingpoints', name: 'festival-signingpoints', priority: 1)]
    public function listFestivalSigningPoints(FestivalRepository $festivalRepository, string $festivalSlug): JsonResponse
    {
        $festivalEntity = $festivalRepository->findOneBy(['slug' => $festivalSlug]);

        $signingPoints = [];
        foreach ($festivalEntity?->getSigningPoints() ?? [] as $signingPoint) {
            $signingPoints[] = [
                'id' => $signingPoint->getId(),
                'name' => $signingPoint->getName(),
                'slug' => $signingPoint->getSlug(),
                'location' => $signingPoint->getLocation(),
            ];
        }

        return new JsonResponse($signingPoints);
    }

    #[Route('/api/festivals/{festivalSlug}/signingpoints/{pointSlug}/autographs', name: 'festival-signingpoints-autographs')]
    public function listFestivalSigningPointAutographs(FestivalRepository $festivalRepository, SigningPointRepository $signingPointRepository, AutographSessionRepository $autographSessionRepository, string $festivalSlug, string $pointSlug): JsonResponse
    {
        $serializer = new SerializerService();
        $festival = $festivalRepository->findOneBy(['slug' => $festivalSlug]);

        $signingPoint = $signingPointRepository->findBy(['slug' => $pointSlug, 'festival' => $festival]);
        $sessions = $autographSessionRepository->findBy(['signingPoint' => $signingPoint], ['startTime' => 'ASC']);

        $autographs = [];
        foreach ($sessions as $session) {
            $autographs[] = [
                'startTime' => $session->getStartTime(),
                'endTime' => $session->getEndTime(),
                'band' => $session->getBand()->getName(),
                'bandSlug' => $session->getBand()->getSlug(),
                'bandId' => $session->getBand()->getId(),
                'signingPoint' => $session->getSigningPoint()->getName(),
                'signingPointSlug' => $session->getSigningPoint()->getSlug(),
                'location' => $session->getSigningPoint()->getLocation(),
            ];
        }

        return JsonResponse::fromJsonString($serializer->serializeCircularReferenceJson($autographs));
    }

    #[Route('/api/festivals/{festivalSlug}/autographs', name: 'festival-autographs', priority: 1)]
    public function listFestivalAutographs(FestivalRepository $festivalRepository, string $festivalSlug): JsonResponse
    {
        $serializer = new SerializerService();
        $festivalEntity = $festivalRepository->findOneBy(['slug' => $festivalSlug]);

        $autographs = [];
        foreach ($festivalEntity?->getSigningPoints() ?? [] as $signingPoint) {
            foreach ($signingPoint->getAutographSessions() as $session) {
                $autographs[] = [
                    'startTime' => $session->getStartTime(),
                    'endTime' => $session->getEndTime(),
                    'band' => $session->getBand()->getName(),
                    'bandSlug' => $session->getBand()->getSlug(),
                    'bandId' => $session->getBand()->getId(),
                    'signingPoint' => $signingPoint->getName(),
                    'signingPointSlug' => $signingPoint->getSlug(),
                    'location' => $signingPoint->getLocation(),
                ];
            }
        }

        usort($autographs, fn ($a, $b) => $a['startTime'] <=> $b['startTime']);

        return JsonResponse::fromJsonString($serializer->serializeCircularReferenceJson($autographs));
    }

    #[Route('/api/festivals/{festivalSlug}/autographs/upnext', name: 'festival-autographs-upnext')]
    public function listFestivalAutographsUpNext(AutographSessionRepository $autographSessionRepository, string $festivalSlug): JsonResponse
    {
        $serializer = new SerializerService();

        date_default_timezone_set('Europe/Berlin');
        $dateNow = date('Y-m-d H:i:00', time());

        $session = $autographSessionRepository->findNextAutographSessions($dateNow);

        $upNext = [];
        if ($session !== null) {
            $upNext[] = [
                'startTime' => $session->getStartTime()->format('H:i:s d.m.Y '),
                'band' => $session->getBand()->getName(),
                'signingPoint' => $session->getSigningPoint()->getName(),
                'location' => $session->getSigningPoint()->getLocation(),
            ];
        }

        return JsonResponse::fromJsonString($serializer->serializeCircularReferenceJson($upNext));
    }
}
