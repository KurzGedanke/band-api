<?php

namespace App\Command;

use App\Entity\Band;
use App\Entity\Festival;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Scrapes band details (image, social links, German description) from the
 * official dongopenair.de band pages, downloads the band image into
 * public/images/band/images/ and links the band to the festival of the year.
 *
 * Existing values are only filled when empty, unless --overwrite is given.
 */
#[AsCommand(
    name: 'app:scrape:dong-bands',
    description: 'Scrape band details from dongopenair.de for a festival year and link the bands to the festival',
)]
class ScrapeDongBandsCommand extends Command
{
    private const SITE = 'https://www.dongopenair.de';
    private const USER_AGENT = 'Mozilla/5.0 (compatible; band-api dong scraper/1.0)';

    /** Map of the link labels used on dongopenair.de to Band fields. */
    private const LINK_MAP = [
        'instagram' => 'instagram',
        'spotify' => 'spotify',
        'bandcamp' => 'bandcamp',
        'apple music' => 'appleMusic',
    ];

    public function __construct(
        private EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('year', null, InputOption::VALUE_REQUIRED, 'Festival year to scrape', '2027')
            ->addOption('festival', null, InputOption::VALUE_REQUIRED, 'Festival slug to link bands to (default: dong-open-air-<year>)')
            ->addOption('only', null, InputOption::VALUE_REQUIRED, 'Comma-separated band slugs to limit scraping to')
            ->addOption('overwrite', null, InputOption::VALUE_NONE, 'Overwrite existing non-null band fields')
            ->addOption('no-images', null, InputOption::VALUE_NONE, 'Do not download band images')
            ->setHelp(<<<'HELP'
                Examples:
                  php bin/console app:scrape:dong-bands --year=2027
                  php bin/console app:scrape:dong-bands --year=2027 --only=gloryhammer,hammerfall --overwrite
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $client = HttpClient::create(['headers' => ['User-Agent' => self::USER_AGENT], 'timeout' => 30]);

        $year = (int) $input->getOption('year');
        if ($year < 2000 || $year > 2100) {
            $io->error('Invalid --year.');

            return Command::INVALID;
        }
        $festivalSlug = $input->getOption('festival') ?? 'dong-open-air-' . $year;
        $overwrite = (bool) $input->getOption('overwrite');
        $noImages = (bool) $input->getOption('no-images');
        $only = array_filter(array_map('trim', explode(',', (string) ($input->getOption('only') ?? ''))));

        $festival = $this->em->getRepository(Festival::class)->findOneBy(['slug' => $festivalSlug]);
        if ($festival === null) {
            $io->error(sprintf('Festival "%s" not found — create it first: app:create-festival <name> <start> <end>', $festivalSlug));

            return Command::FAILURE;
        }

        $io->writeln(sprintf('Fetching band list for %d from %s/bands/ …', $year, self::SITE));
        $listHtml = $client->request('GET', self::SITE . '/bands/', ['query' => ['doa_year' => $year]])->getContent();
        $listHtml = html_entity_decode($listHtml, \ENT_QUOTES | \ENT_HTML5);
        preg_match_all('#band-details/\?band=([^&"]+)&doa_year=' . $year . '#', $listHtml, $m);
        $names = array_values(array_unique(array_map('urldecode', $m[1] ?? [])));
        if ($names === []) {
            $io->error('No bands found on the band list page.');

            return Command::FAILURE;
        }
        $io->writeln(sprintf('Found %d band(s).', \count($names)));

        $slugger = new AsciiSlugger();
        $bandRepo = $this->em->getRepository(Band::class);
        $imageDir = \dirname(__DIR__, 2) . '/public/images/band/images';

        $created = 0;
        $updated = 0;
        $linked = 0;
        $images = 0;
        $skipped = 0;

        foreach ($names as $name) {
            $slug = $slugger->slug($name)->lower()->toString();
            if ($only !== [] && !\in_array($slug, $only, true)) {
                ++$skipped;
                continue;
            }

            $pageUrl = self::SITE . '/band-details/?band=' . urlencode($name) . '&doa_year=' . $year;
            try {
                $html = $client->request('GET', $pageUrl)->getContent();
            } catch (\Throwable $e) {
                $io->warning(sprintf('Could not fetch %s: %s', $pageUrl, $e->getMessage()));
                continue;
            }

            $parsed = $this->parseBandPage($html, $year);

            $band = $bandRepo->findOneBy(['slug' => $slug]);
            if ($band === null) {
                $band = new Band();
                $band->setName($name);
                $band->setSlug($slug);
                $this->em->persist($band);
                ++$created;
            }

            $changed = false;
            foreach (['instagram', 'spotify', 'appleMusic', 'bandcamp'] as $field) {
                $value = $parsed['links'][$field] ?? null;
                if ($value === null) {
                    continue;
                }
                $setter = 'set' . ucfirst($field);
                if ($overwrite || $band->{'get' . ucfirst($field)}() === null) {
                    $band->{$setter}($value);
                    $changed = true;
                }
            }
            if ($parsed['description'] !== null && ($overwrite || $band->getDescriptionDe() === null)) {
                $band->setDescriptionDe($parsed['description']);
                $changed = true;
            }

            if (!$noImages && $parsed['imageUrl'] !== null) {
                $file = $slug . '.jpg';
                $target = $imageDir . '/' . $file;
                if ($overwrite || !is_file($target)) {
                    try {
                        $imgData = $client->request('GET', $parsed['imageUrl'])->getContent();
                        if (@file_put_contents($target, $imgData) !== false) {
                            ++$images;
                        }
                    } catch (\Throwable $e) {
                        $io->warning(sprintf('Image download failed for %s: %s', $name, $e->getMessage()));
                    }
                }
                if (($overwrite || $band->getImage() === null) && is_file($target)) {
                    $band->setImage($file);
                    $changed = true;
                }
            }

            if (!$festival->getBands()->contains($band)) {
                $festival->addBand($band);
                ++$linked;
            }

            if ($changed) {
                ++$updated;
            }
            $io->writeln(sprintf('  %-30s %s', $name, $band->getImage() !== null ? '[img] ' : '') . ($parsed['description'] !== null ? '[text] ' : '') . implode(',', array_keys(array_filter($parsed['links']))));
        }

        $this->em->flush();

        $io->success(sprintf(
            'Done: %d band(s) processed (%d created, %d updated, %d linked to %s, %d image(s) downloaded, %d skipped).',
            \count($names) - $skipped,
            $created,
            $updated,
            $linked,
            $festivalSlug,
            $images,
            $skipped,
        ));

        return Command::SUCCESS;
    }

    /**
     * @return array{imageUrl: ?string, description: ?string, links: array<string, string>}
     */
    private function parseBandPage(string $html, int $year): array
    {
        $result = ['imageUrl' => null, 'description' => null, 'links' => []];

        // Band image hosted by the dong_magic plugin: /wp-content/plugins/dong_magic/files/doa_<year>/bands/<file>
        if (preg_match('#src="([^"]*dong_magic/files/doa_' . $year . '/bands/[^"]+?)"#i', $html, $m)) {
            $url = html_entity_decode($m[1], \ENT_QUOTES | \ENT_HTML5);
            $url = preg_replace('/\?.*$/', '', $url); // strip cache buster (?v=1)
            $result['imageUrl'] = str_starts_with($url, 'http') ? $url : self::SITE . $url;
        }

        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        $xpath = new \DOMXPath($doc);

        // Description: first substantial <p> inside the entry-content that is not a link label paragraph.
        foreach ($xpath->query('//div[contains(@class,"entry-content")]//p[not(b)]') ?: [] as $p) {
            /** @var \DOMElement $p */
            $text = trim(preg_replace('/\s+/', ' ', $p->textContent));
            if (mb_strlen($text) > 50) {
                $result['description'] = html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5);
                break;
            }
        }

        // Links: <p><b>Label</b>: <a href="…"></p>
        foreach ($xpath->query('//div[contains(@class,"entry-content")]//p[b]') ?: [] as $p) {
            /** @var \DOMElement $p */
            $label = strtolower(trim($p->getElementsByTagName('b')->item(0)?->textContent ?? ''));
            $a = $p->getElementsByTagName('a')->item(0);
            if ($a === null || !isset(self::LINK_MAP[$label])) {
                continue;
            }
            $href = trim($a->getAttribute('href'));
            if ($href !== '') {
                $result['links'][self::LINK_MAP[$label]] = $href;
            }
        }

        return $result;
    }
}
