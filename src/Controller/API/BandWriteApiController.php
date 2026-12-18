<?php

namespace App\Controller\API;

use App\Entity\Band;
use App\Entity\TimeSlot;
use App\Repository\BandRepository;
use App\Repository\FestivalRepository;
use App\Repository\StageRepository;
use App\Repository\TimeSlotRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Write API (admin only): create bands idempotently and assign them to a
 * festival stage by creating a time slot.
 *
 * Both endpoints check for an existing entry first and return it with
 * "created": false instead of creating a duplicate.
 */
#[IsGranted('ROLE_ADMIN')]
class BandWriteApiController extends AbstractController
{
    /** Naive timestamps (no offset in the string) are interpreted in this timezone. */
    private const APP_TIMEZONE = 'Europe/Berlin';

    #[Route('/api/bands', name: 'api-band-create', methods: ['POST'])]
    public function createBand(Request $request, BandRepository $bandRepository, EntityManagerInterface $em): JsonResponse
    {
        $data = $this->jsonBody($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            return $this->error('Field "name" is required and must be a non-empty string.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $slugger = new AsciiSlugger();
        $slug = isset($data['slug']) && trim((string) $data['slug']) !== ''
            ? $slugger->slug((string) $data['slug'])->lower()->toString()
            : $slugger->slug($name)->lower()->toString();

        // Duplicate check: by slug first, then by name (case-insensitive).
        $band = $bandRepository->findOneBy(['slug' => $slug]);
        if ($band === null) {
            $band = $bandRepository->createQueryBuilder('b')
                ->where('LOWER(b.Name) = LOWER(:name)')
                ->setParameter('name', $name)
                ->getQuery()
                ->getOneOrNullResult();
        }

        if ($band !== null) {
            return new JsonResponse(['created' => false, 'band' => $this->bandToArray($band)], Response::HTTP_OK);
        }

        // Make sure the generated slug is unique (append -2, -3, ... if taken).
        $baseSlug = $slug;
        $i = 2;
        while ($bandRepository->findOneBy(['slug' => $slug]) !== null) {
            $slug = $baseSlug . '-' . $i++;
        }

        $band = new Band();
        $band->setName($name);
        $band->setSlug($slug);
        foreach (['genre', 'logo', 'image', 'instagram', 'spotify', 'appleMusic', 'bandcamp'] as $field) {
            if (\array_key_exists($field, $data) && $data[$field] !== null) {
                $setter = 'set' . ucfirst($field);
                $band->{$setter}((string) $data[$field]);
            }
        }
        if (isset($data['descriptionDe'])) {
            $band->setDescriptionDe((string) $data['descriptionDe']);
        }
        if (isset($data['descriptionEn'])) {
            $band->setDescriptionEn((string) $data['descriptionEn']);
        }

        $em->persist($band);
        $em->flush();

        return new JsonResponse(['created' => true, 'band' => $this->bandToArray($band)], Response::HTTP_CREATED);
    }

    /**
     * Link an existing band to a festival without a stage/time (confirmed band,
     * running order may follow later). Idempotent: an already-linked band is
     * returned with "created": false (HTTP 200).
     */
    #[Route('/api/festivals/{festivalSlug}/bands', name: 'api-festival-band-link', methods: ['POST'], priority: 1)]
    public function linkBandToFestival(
        string $festivalSlug,
        Request $request,
        FestivalRepository $festivalRepository,
        BandRepository $bandRepository,
        EntityManagerInterface $em,
    ): JsonResponse {
        $festival = $festivalRepository->findOneBy(['slug' => $festivalSlug]);
        if ($festival === null) {
            return $this->error(sprintf('Festival "%s" not found.', $festivalSlug), Response::HTTP_NOT_FOUND);
        }

        $data = $this->jsonBody($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $bandSlug = trim((string) ($data['bandSlug'] ?? ''));
        if ($bandSlug === '') {
            return $this->error('Field "bandSlug" is required.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $band = $bandRepository->findOneBy(['slug' => $bandSlug]);
        if ($band === null) {
            return $this->error(sprintf('Band "%s" not found — create it first via POST /api/bands.', $bandSlug), Response::HTTP_NOT_FOUND);
        }

        if ($festival->getBands()->contains($band)) {
            return new JsonResponse(['created' => false, 'festivalSlug' => $festivalSlug, 'band' => $this->bandToArray($band)], Response::HTTP_OK);
        }

        $festival->addBand($band);
        $em->flush();

        return new JsonResponse(['created' => true, 'festivalSlug' => $festivalSlug, 'band' => $this->bandToArray($band)], Response::HTTP_CREATED);
    }

    #[Route('/api/festivals/{festivalSlug}/stages/{stageSlug}/timeslots', name: 'api-timeslot-create', methods: ['POST'], priority: 1)]
    public function createTimeSlot(
        string $festivalSlug,
        string $stageSlug,
        Request $request,
        FestivalRepository $festivalRepository,
        StageRepository $stageRepository,
        BandRepository $bandRepository,
        TimeSlotRepository $timeSlotRepository,
        EntityManagerInterface $em,
    ): JsonResponse {
        $festival = $festivalRepository->findOneBy(['slug' => $festivalSlug]);
        if ($festival === null) {
            return $this->error(sprintf('Festival "%s" not found.', $festivalSlug), Response::HTTP_NOT_FOUND);
        }

        $stage = $stageRepository->findOneBy(['slug' => $stageSlug, 'festival' => $festival]);
        if ($stage === null) {
            return $this->error(sprintf('Stage "%s" not found for festival "%s".', $stageSlug, $festivalSlug), Response::HTTP_NOT_FOUND);
        }

        $data = $this->jsonBody($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $bandSlug = trim((string) ($data['bandSlug'] ?? ''));
        if ($bandSlug === '') {
            return $this->error('Field "bandSlug" is required.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $band = $bandRepository->findOneBy(['slug' => $bandSlug]);
        if ($band === null) {
            return $this->error(sprintf('Band "%s" not found — create it first via POST /api/bands.', $bandSlug), Response::HTTP_NOT_FOUND);
        }

        $startRaw = $data['startTime'] ?? null;
        if (!\is_string($startRaw) || trim($startRaw) === '') {
            return $this->error('Field "startTime" is required (ISO 8601, e.g. "2026-07-17T20:00:00+02:00").', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $startTime = $this->parseDateTime($startRaw);
        if ($startTime === null) {
            return $this->error(sprintf('Field "startTime" is not a valid date/time: "%s".', $startRaw), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $endTime = null;
        if (isset($data['endTime']) && \is_string($data['endTime']) && trim($data['endTime']) !== '') {
            $endTime = $this->parseDateTime($data['endTime']);
            if ($endTime === null) {
                return $this->error(sprintf('Field "endTime" is not a valid date/time: "%s".', $data['endTime']), Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            if ($endTime <= $startTime) {
                return $this->error('Field "endTime" must be after "startTime".', Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        // Duplicate check: same band on the same stage starting at the same time.
        $existing = $timeSlotRepository->findOneBy(['stage' => $stage, 'band' => $band, 'startTime' => $startTime]);
        if ($existing !== null) {
            return new JsonResponse(['created' => false, 'timeslot' => $this->timeSlotToArray($existing)], Response::HTTP_OK);
        }

        $timeSlot = new TimeSlot();
        $timeSlot->setBand($band);
        $timeSlot->setStage($stage);
        $timeSlot->setStartTime($startTime);
        $timeSlot->setEndTime($endTime);

        // Link the band to the festival so it shows up in /api/festivals/{slug}/bands.
        $festival->addBand($band);

        $em->persist($timeSlot);
        $em->flush();

        return new JsonResponse(['created' => true, 'timeslot' => $this->timeSlotToArray($timeSlot)], Response::HTTP_CREATED);
    }

    /**
     * Update an existing band. The slug is the stable identifier and is not
     * editable. Only the fields present in the JSON body are changed.
     */
    #[Route('/api/bands/{bandSlug}', name: 'api-band-update', methods: ['PATCH', 'PUT'])]
    public function updateBand(string $bandSlug, Request $request, BandRepository $bandRepository, EntityManagerInterface $em): JsonResponse
    {
        $band = $bandRepository->findOneBy(['slug' => $bandSlug]);
        if ($band === null) {
            return $this->error(sprintf('Band "%s" not found.', $bandSlug), Response::HTTP_NOT_FOUND);
        }

        $data = $this->jsonBody($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $fields = ['name', 'genre', 'logo', 'image', 'instagram', 'spotify', 'appleMusic', 'bandcamp', 'descriptionDe', 'descriptionEn'];
        $touched = false;
        foreach ($fields as $field) {
            if (!\array_key_exists($field, $data)) {
                continue;
            }
            $value = $data[$field];
            if ($value !== null && !\is_string($value)) {
                return $this->error(sprintf('Field "%s" must be a string or null.', $field), Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $setter = 'set' . ucfirst($field);
            $band->{$setter}($value === null ? null : (string) $value);
            $touched = true;
        }

        if (!$touched) {
            return $this->error('No updatable fields given. Allowed: ' . implode(', ', $fields), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $em->flush();

        return new JsonResponse(['updated' => true, 'band' => $this->bandToArray($band)], Response::HTTP_OK);
    }

    /**
     * Update the start/end time of an existing time slot (e.g. when the
     * running order changes). The slot must belong to the given stage/festival.
     */
    #[Route('/api/festivals/{festivalSlug}/stages/{stageSlug}/timeslots/{id}', name: 'api-timeslot-update', methods: ['PATCH', 'PUT'])]
    public function updateTimeSlot(
        string $festivalSlug,
        string $stageSlug,
        int $id,
        Request $request,
        FestivalRepository $festivalRepository,
        StageRepository $stageRepository,
        TimeSlotRepository $timeSlotRepository,
        EntityManagerInterface $em,
    ): JsonResponse {
        $festival = $festivalRepository->findOneBy(['slug' => $festivalSlug]);
        if ($festival === null) {
            return $this->error(sprintf('Festival "%s" not found.', $festivalSlug), Response::HTTP_NOT_FOUND);
        }
        $stage = $stageRepository->findOneBy(['slug' => $stageSlug, 'festival' => $festival]);
        if ($stage === null) {
            return $this->error(sprintf('Stage "%s" not found for festival "%s".', $stageSlug, $festivalSlug), Response::HTTP_NOT_FOUND);
        }

        $timeSlot = $timeSlotRepository->find($id);
        if ($timeSlot === null || $timeSlot->getStage()?->getId() !== $stage->getId()) {
            return $this->error(sprintf('Time slot #%d not found on stage "%s" of festival "%s".', $id, $stageSlug, $festivalSlug), Response::HTTP_NOT_FOUND);
        }

        $data = $this->jsonBody($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $touched = false;
        if (\array_key_exists('startTime', $data)) {
            if (!\is_string($data['startTime']) || trim($data['startTime']) === '') {
                return $this->error('Field "startTime" must be an ISO 8601 string.', Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $startTime = $this->parseDateTime($data['startTime']);
            if ($startTime === null) {
                return $this->error(sprintf('Field "startTime" is not a valid date/time: "%s".', $data['startTime']), Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $timeSlot->setStartTime($startTime);
            $touched = true;
        }
        if (\array_key_exists('endTime', $data)) {
            if ($data['endTime'] === null) {
                $timeSlot->setEndTime(null);
                $touched = true;
            } elseif (\is_string($data['endTime']) && trim($data['endTime']) !== '') {
                $endTime = $this->parseDateTime($data['endTime']);
                if ($endTime === null) {
                    return $this->error(sprintf('Field "endTime" is not a valid date/time: "%s".', $data['endTime']), Response::HTTP_UNPROCESSABLE_ENTITY);
                }
                $timeSlot->setEndTime($endTime);
                $touched = true;
            } else {
                return $this->error('Field "endTime" must be an ISO 8601 string or null.', Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        if (!$touched) {
            return $this->error('No updatable fields given. Allowed: startTime, endTime', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($timeSlot->getEndTime() !== null && $timeSlot->getEndTime() <= $timeSlot->getStartTime()) {
            return $this->error('Field "endTime" must be after "startTime".', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $em->flush();

        return new JsonResponse(['updated' => true, 'timeslot' => $this->timeSlotToArray($timeSlot)], Response::HTTP_OK);
    }

    private function jsonBody(Request $request): array|JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->error('Request body must be a JSON object.', Response::HTTP_BAD_REQUEST);
        }

        return $data;
    }

    private function parseDateTime(string $value): ?\DateTime
    {
        try {
            // Naive timestamps (no offset) are interpreted in the app timezone;
            // an explicit offset in the string still wins.
            return new \DateTime($value, new \DateTimeZone(self::APP_TIMEZONE));
        } catch (\Exception) {
            return null;
        }
    }

    private function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $message], $status);
    }

    private function bandToArray(Band $band): array
    {
        return [
            'id' => $band->getId(),
            'name' => $band->getName(),
            'slug' => $band->getSlug(),
            'genre' => $band->getGenre(),
            'logo' => $band->getLogo(),
            'image' => $band->getImage(),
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

    private function timeSlotToArray(TimeSlot $timeSlot): array
    {
        return [
            'id' => $timeSlot->getId(),
            'startTime' => $timeSlot->getStartTime()?->format(\DateTimeInterface::ATOM),
            'endTime' => $timeSlot->getEndTime()?->format(\DateTimeInterface::ATOM),
            'band' => $timeSlot->getBand()?->getName(),
            'bandSlug' => $timeSlot->getBand()?->getSlug(),
            'stage' => $timeSlot->getStage()?->getName(),
            'stageSlug' => $timeSlot->getStage()?->getSlug(),
            'festivalSlug' => $timeSlot->getFestival()?->getSlug(),
        ];
    }
}
