<?php

namespace App\Command;

use App\Entity\Band;
use App\Entity\Festival;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[AsCommand(
    name: 'app:create-festival',
    description: 'Create a festival (idempotent by slug) and optionally confirm bands for it — without time slots, so bands are listed before the running order exists',
)]
class CreateFestivalCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::REQUIRED, 'Festival name, e.g. "Dong Open Air 2027"')
            ->addArgument('startDate', InputArgument::REQUIRED, 'First day, Y-m-d')
            ->addArgument('endDate', InputArgument::REQUIRED, 'Last day, Y-m-d')
            ->addOption('band', 'b', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Band name to confirm for the festival (repeatable). Created if missing, linked without a time slot.')
            ->setHelp(<<<'HELP'
                Example:
                  php bin/console app:create-festival "Dong Open Air 2027" 2027-07-15 2027-07-17 \
                      -b Gloryhammer -b HammerFall -b "Rotting Christ"

                Running it again is safe: the festival is matched by slug and updated,
                bands are matched by slug and only linked once.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $name = trim((string) $input->getArgument('name'));
        if ($name === '') {
            $io->error('Festival name must not be empty.');

            return Command::INVALID;
        }

        // DBAL's DATE type requires mutable \DateTime, not \DateTimeImmutable.
        $startDate = \DateTime::createFromFormat('!Y-m-d', (string) $input->getArgument('startDate'));
        $endDate = \DateTime::createFromFormat('!Y-m-d', (string) $input->getArgument('endDate'));
        if ($startDate === false || $endDate === false || $startDate->format('Y-m-d') !== (string) $input->getArgument('startDate') || $endDate->format('Y-m-d') !== (string) $input->getArgument('endDate')) {
            $io->error('Dates must be valid Y-m-d values.');

            return Command::INVALID;
        }
        if ($endDate < $startDate) {
            $io->error('endDate must not be before startDate.');

            return Command::INVALID;
        }

        $slugger = new AsciiSlugger();
        $slug = $slugger->slug($name)->lower()->toString();

        $festivalRepo = $this->em->getRepository(Festival::class);
        $bandRepo = $this->em->getRepository(Band::class);

        $festival = $festivalRepo->findOneBy(['slug' => $slug]);
        $createdFestival = false;
        if ($festival === null) {
            $festival = new Festival();
            $festival->setName($name); // setName() also generates the slug
            $createdFestival = true;
            $this->em->persist($festival);
        } else {
            $festival->setName($name);
        }
        $festival->setStartDate($startDate);
        $festival->setEndDate($endDate);

        $bandsCreated = 0;
        $bandsLinked = 0;
        $bandsConfirmed = 0;
        foreach ($input->getOption('band') as $bandName) {
            $bandName = trim((string) $bandName);
            if ($bandName === '') {
                continue;
            }
            ++$bandsConfirmed;
            $bandSlug = $slugger->slug($bandName)->lower()->toString();
            $band = $bandRepo->findOneBy(['slug' => $bandSlug]);
            if ($band === null) {
                $band = new Band();
                $band->setName($bandName);
                $band->setSlug($bandSlug);
                $this->em->persist($band);
                ++$bandsCreated;
            }
            if (!$festival->getBands()->contains($band)) {
                $festival->addBand($band);
                ++$bandsLinked;
            }
        }

        $this->em->flush();

        $io->success(sprintf(
            'Festival "%s" (%s, %s – %s) %s — %d band(s) confirmed (%d newly created, %d newly linked).',
            $festival->getName(),
            $festival->getSlug(),
            $festival->getStartDate()->format('Y-m-d'),
            $festival->getEndDate()->format('Y-m-d'),
            $createdFestival ? 'created' : 'updated',
            $bandsConfirmed,
            $bandsCreated,
            $bandsLinked,
        ));

        return Command::SUCCESS;
    }
}
