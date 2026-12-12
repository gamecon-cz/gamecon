<?php

declare(strict_types=1);

namespace Gamecon\Cache;

use Gamecon\Aktivita\Aktivita;
use Gamecon\Aktivita\EditorTagu;
use Gamecon\Aktivita\FiltrAktivity;
use Gamecon\BackgroundProcess\BackgroundProcessService;
use Gamecon\Jazyk\AktualniJazyk;
use Gamecon\Jazyk\Jazyk;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Service\ResetInterface;

class ProgramStaticFileGenerator implements ResetInterface
{
    private readonly string $outputDir;
    private readonly string $dirtyFlagsDir;

    /**
     * @var array<int, Aktivita[]>
     */
    private array $activitiesCache = [];

    public function __construct(
        private readonly SystemoveNastaveni $systemoveNastaveni,
    ) {
        $this->outputDir = $systemoveNastaveni->publicCacheDir() . '/program';
        $this->dirtyFlagsDir = $systemoveNastaveni->privateCacheDir() . '/program';
    }

    public function generateActivities(int $rok): string
    {
        return self::veSdilenemJazyce(function () use ($rok): string {
            $activities = $this->loadActivities($rok);

            $aktivityNeprihlasen = [];
            foreach ($activities as $activity) {
                if (! $activity->zacatek() || ! $activity->konec() || ! $activity->viditelnaPro(null)) {
                    continue;
                }
                $aktivityNeprihlasen[] = self::aktivitaDoPole($activity);
            }

            return $this->writeJsonFile('aktivity', $rok, $aktivityNeprihlasen);
        });
    }

    /**
     * Statické JSONy sdílí všechny jazyky webu a regeneraci spouští i `/en/api/programManifest`.
     * Vznikají proto vždy ve výchozím jazyce (jako ve workeru, kde jazyk požadavku není), ne v jazyce
     * návštěvníka, který regeneraci zrovna spustil. Texty pro návštěvníka překládá až Preact.
     *
     * @template T
     *
     * @param callable(): T $generovani
     *
     * @return T
     */
    private static function veSdilenemJazyce(callable $generovani): mixed
    {
        return AktualniJazyk::provedVJazyce(Jazyk::vychozi(), $generovani);
    }

    /**
     * Převede aktivitu na asociativní pole ve stejné struktuře, jakou
     * frontend očekává v {@see \ApiAktivitaNepřihlášen} (TypeScript typu
     * `ApiAktivitaNepřihlášen` v ui/src/api/program/index.ts).
     *
     * Tuto metodu MUSÍ používat každý endpoint, který skládá objekt aktivity
     * pro veřejný program (statické JSONy i aktivitySkryte v uživatelském API),
     * aby se struktura nemohla rozejít mezi různými cestami.
     *
     * Předpokládá, že $activity má naplněný zacatek() a konec().
     *
     * Nedávej sem texty v jazyce stránky (t(), DatumVJazyce): uživatelské API ji volá v jazyce
     * požadavku, statické JSONy ve výchozím jazyce, a obě cesty se musí shodovat. Překládá Preact.
     * Text z DB, který má anglickou verzi, jde proto do JSONu v obou jazycích (`linie` a `linieEn`).
     *
     * @return array<string, mixed>
     */
    public static function aktivitaDoPole(
        Aktivita $activity,
    ): array {
        $zacatekAktivity = $activity->zacatek();
        $konecAktivity = $activity->konec();

        $vypraveci = array_map(
            fn (\Uzivatel $organizator) => $organizator->jmenoNaWebu(),
            $activity->organizatori(),
        );

        $aktivitaRes = [
            'id'          => $activity->id(),
            'nazev'       => $activity->nazev(),
            'kratkyPopis' => $activity->kratkyPopis(),
            'popisId'     => $activity->popisId(),
            'obrazek'     => (string) $activity->obrazek(),
            'vypraveci'   => $vypraveci,
            'stitkyId'    => $activity->tagyId(),
            'cenaZaklad'  => intval($activity->cenaZaklad()),
            'casText'     => $zacatekAktivity->format('G:i') . '&ndash;' . $konecAktivity->format('G:i'),
            'cas'         => [
                'od' => $zacatekAktivity->getTimestamp() * 1000,
                'do' => $konecAktivity->getTimestamp() * 1000,
            ],
            // český název je klíč (seskupení, filtr ?linie=), anglický jen k zobrazení, bez překladu český
            'linie'           => $activity->typ()->nazev(),
            'linieEn'         => $activity->typ()->getNazevVJazyce(Jazyk::ANGLICTINA),
            'jazyk'           => $activity->jazyk()->value,
            'turnajId'        => $activity->turnaj()?->getId(),
            'turnajKolo'      => $activity->turnajKolo(),
            'vBudoucnu'       => $activity->vBudoucnu(),
            'vdalsiVlne'      => $activity->vDalsiVlne(),
            'probehnuta'      => $activity->probehnuta(),
            'jeBrigadnicka'   => $activity->jeBrigadnicka(),
            'prihlasovatelna' => $activity->prihlasovatelna(),
            'tymova'          => $activity->tymova(),
            'tymovaKapacita'  => $activity->tymovaKapacita(),
        ];

        return $aktivitaRes;
    }

    public function generatePopisy(int $rok): string
    {
        return self::veSdilenemJazyce(function () use ($rok): string {
            $aktivity = $this->loadActivities($rok);

            $popisy = [];
            foreach ($aktivity as $aktivita) {
                $popisy[] = [
                    'id'    => $aktivita->popisId(),
                    'popis' => $aktivita->popis(),
                ];
            }

            return $this->writeJsonFile('popisy', $rok, $popisy);
        });
    }

    public function generateStitky(int $rok): string
    {
        return self::veSdilenemJazyce(function () use ($rok): string {
            $editorTagu = new EditorTagu();
            $tagy = $editorTagu->getTagy();

            $tagyProJson = array_map(
                static function (
                    $tag,
                ) {
                    // český název kategorie je klíč (seskupení ve filtru), anglické názvy jsou jen k zobrazení,
                    // bez překladu české (JSON sdílí oba jazyky webu, viz veSdilenemJazyce())
                    return [
                        'id'      => (int) $tag['id'],
                        'nazev'   => $tag['nazev'],
                        'nazevEn' => $tag['nazev_en'] !== ''
                            ? $tag['nazev_en']
                            : $tag['nazev'],
                        'nazevKategorie'   => $tag['nazev_kategorie'],
                        'nazevKategorieEn' => $tag['nazev_kategorie_en'] !== ''
                            ? $tag['nazev_kategorie_en']
                            : $tag['nazev_kategorie'],
                    ];
                },
                $tagy,
            );

            return $this->writeJsonFile('tagy', $rok, $tagyProJson);
        });
    }

    public function generateObsazenosti(int $rok): string
    {
        return self::veSdilenemJazyce(function () use ($rok): string {
            $aktivity = $this->loadActivities($rok);

            $aktivityObsazenost = [];
            foreach ($aktivity as $aktivita) {
                $aktivityObsazenost[] = [
                    'idAktivity' => $aktivita->id(),
                    'obsazenost' => $aktivita->obsazenostObj(),
                ];
            }

            return $this->writeJsonFile('obsazenosti', $rok, $aktivityObsazenost);
        });
    }

    /**
     * @param array<string, string> $freshFiles Mapa {@see ProgramStaticFileType}->value => jméno
     *                                          právě vygenerovaného souboru (návratová hodnota generateX()). Pro tyto
     *                                          typy se do manifestu zapíše přesně toto jméno – deterministicky, bez
     *                                          ohledu na mtime na disku.
     */
    public function updateManifest(int $rok, array $freshFiles = []): void
    {
        $outputDir = $this->outputDir;
        $manifestPath = $this->getManifestPath($rok);

        // Read existing manifest to preserve unchanged filenames
        $manifest = [];
        if (file_exists($manifestPath)) {
            $manifest = json_decode(file_get_contents($manifestPath), true)
                ?: [];
        }

        // Find current files for each type
        foreach (ProgramStaticFileType::cases() as $type) {
            // Preferuj přesné jméno souboru vrácené generátorem pro tenhle běh.
            // Spoléhat se na mtime je nespolehlivé: writeJsonFile() deduplikuje
            // podle hashe obsahu a při shodě zápis PŘESKOČÍ (ponechá starý mtime).
            // Když se stav programu vrátí do dřívějšího (bajt po bajtu shodného)
            // stavu, aktuální soubor má starý mtime, kdežto novější – teď už
            // neplatný – mezistav by v řazení „nejnovější podle mtime" vyhrál a
            // zamrazil manifest na neaktuálních datech (např. plná obsazenost).
            if (isset($freshFiles[$type->value])) {
                $manifest[$type->value] = $freshFiles[$type->value];
                continue;
            }

            // Fallback pro volající, kteří jméno nedodali (první běh apod.):
            // vezmi nejnověji upravený soubor.
            $pattern = "{$outputDir}/{$type->value}-{$rok}-*.json";
            $files = glob($pattern);
            if ($files) {
                usort($files, fn (
                    $a,
                    $b,
                ) => filemtime($b) - filemtime($a));
                $manifest[$type->value] = basename($files[0]);
                continue;
            }

            // Typ ještě nikdy nevznikl: worker generuje jen to, co má dirty flag, takže na
            // čerstvé cache (nový ročník, nové nasazení) by po první úpravě aktivity vznikl
            // manifest bez štítků. Program na webu pak žádá soubor „undefined“ a neukáže nic,
            // a regenerateAll() to nespraví, protože manifest už existuje.
            $manifest[$type->value] = $this->generate($type, $rok);
        }

        $tmpPath = "{$outputDir}/.tmp-manifest-{$rok}.json";
        file_put_contents($tmpPath, json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        rename($tmpPath, $manifestPath);
    }

    /**
     * Manifest je úplný, když má soubor pro každý typ a ten soubor existuje.
     */
    public function isManifestComplete(int $rok): bool
    {
        $manifest = $this->readManifest($rok);
        if ($manifest === null) {
            return false;
        }
        foreach (ProgramStaticFileType::cases() as $type) {
            if (empty($manifest[$type->value]) || ! file_exists($this->outputDir . '/' . $manifest[$type->value])) {
                return false;
            }
        }

        return true;
    }

    private function generate(ProgramStaticFileType $type, int $rok): string
    {
        return match ($type) {
            ProgramStaticFileType::AKTIVITY    => $this->generateActivities($rok),
            ProgramStaticFileType::POPISY      => $this->generatePopisy($rok),
            ProgramStaticFileType::OBSAZENOSTI => $this->generateObsazenosti($rok),
            ProgramStaticFileType::TAGY        => $this->generateStitky($rok),
        };
    }

    public function regenerateAll(int $rok): void
    {
        $fileLock = new FileLock($this->systemoveNastaveni);
        $fileLock->lock("program-static-{$rok}");
        try {
            // Double-check: another process may have generated while we waited
            if ($this->isManifestComplete($rok)) {
                return;
            }
            $freshFiles = [
                ProgramStaticFileType::AKTIVITY->value    => $this->generateActivities($rok),
                ProgramStaticFileType::POPISY->value      => $this->generatePopisy($rok),
                ProgramStaticFileType::OBSAZENOSTI->value => $this->generateObsazenosti($rok),
                ProgramStaticFileType::TAGY->value        => $this->generateStitky($rok),
            ];
            $this->updateManifest($rok, $freshFiles);
        } finally {
            $fileLock->unlock("program-static-{$rok}");
        }
    }

    public function cleanup(int $rok): void
    {
        $outputDir = $this->outputDir;
        $manifestPath = $this->getManifestPath($rok);

        if (! file_exists($manifestPath)) {
            return;
        }

        $manifest = json_decode(file_get_contents($manifestPath), true)
            ?: [];
        $referencedFiles = array_values($manifest);
        $referencedFiles[] = basename($manifestPath);

        $oneHourAgo = time() - 3600;

        foreach (glob("{$outputDir}/*-{$rok}*.json") as $file) {
            $filename = basename($file);
            if (! in_array($filename, $referencedFiles, true) && filemtime($file) < $oneHourAgo) {
                unlink($file);
            }
        }
    }

    public function getManifestPath(int $rok): string
    {
        return $this->outputDir . "/manifest-{$rok}.json";
    }

    /**
     * @return array{string: string}|null Current manifest or null if not found
     */
    public function readManifest(?int $rok = null): ?array
    {
        $rok = $rok ?? $this->systemoveNastaveni->rocnik();
        $manifestPath = $this->getManifestPath($rok);
        if (! file_exists($manifestPath)) {
            return null;
        }

        return json_decode(file_get_contents($manifestPath), true)
            ?: null;
    }

    public function touchDirtyFlag(
        ProgramStaticFileType $type,
        bool $tryStartWorker = true,
    ): void {
        (new Filesystem())->mkdir($this->dirtyFlagsDir);

        $rocnik = $this->systemoveNastaveni->rocnik();

        touch("{$this->dirtyFlagsDir}/dirty-{$type->value}-{$rocnik}");

        if ($tryStartWorker) {
            $this->tryStartWorker();
        }
    }

    public function hasDirtyFlag(
        ProgramStaticFileType $type,
    ): bool {
        $rocnik = $this->systemoveNastaveni->rocnik();

        return file_exists($this->dirtyFlagsDir . "/dirty-{$type->value}-{$rocnik}");
    }

    public function deleteDirtyFlag(
        ProgramStaticFileType $type,
    ): void {
        $rocnik = $this->systemoveNastaveni->rocnik();
        $path = $this->dirtyFlagsDir . "/dirty-{$type->value}-{$rocnik}";
        if (file_exists($path)) {
            (new Filesystem())->remove($path);
        }
    }

    /**
     * Try to start the background worker if it's not already running.
     * Safe to call from any context — silently ignores failures.
     */
    public function tryStartWorker(): void
    {
        try {
            $backgroundProcessService = BackgroundProcessService::vytvorZGlobals();
            if (! $backgroundProcessService->isProcessRunning(BackgroundProcessService::COMMAND_PROGRAM_STATIC_FILES)) {
                $workerPath = __DIR__ . '/../../admin/scripts/zvlastni/program/_program-static-files-worker.php';
                $rocnik = $this->systemoveNastaveni->rocnik();
                $backgroundProcessService->startBackgroundProcess(
                    BackgroundProcessService::COMMAND_PROGRAM_STATIC_FILES,
                    $workerPath,
                    [
                        'rok' => (string) $rocnik,
                    ],
                );
            }
        } catch (\Throwable $e) {
            // Worker start failure is not critical
        }
    }

    /**
     * @return Aktivita[]
     */
    private function loadActivities(int $rok): array
    {
        if (! array_key_exists($rok, $this->activitiesCache)) {
            $this->activitiesCache[$rok] = Aktivita::zFiltru(
                systemoveNastaveni: $this->systemoveNastaveni,
                filtr: [
                    FiltrAktivity::ROK => $rok,
                ],
                prednacitat: true,
            );
        }

        return $this->activitiesCache[$rok];
    }

    public function reset(): void
    {
        $this->activitiesCache = [];
        // Worker běží jako jeden dlouho žijící proces přes víc iterací. Bez tohoto
        // by statická Aktivita::$prihlaseniRawCache držela seznam přihlášených
        // z předchozí iterace (+= nikdy nepřepíše existující id), takže regenerace
        // vyvolaná odhlášením by přepočítala obsazenost ze zastaralých dat.
        Aktivita::smazCache();
    }

    private function writeJsonFile(
        string $type,
        int $rok,
        array $data,
    ): string {
        $outputDir = $this->outputDir;
        (new Filesystem())->mkdir($outputDir, 0775);

        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $hash = md5($json);
        $filename = "{$type}-{$rok}-{$hash}.json";
        $filepath = "{$outputDir}/{$filename}";

        // Skip write if file with same hash already exists
        if (file_exists($filepath)) {
            return $filename;
        }

        $tmpPath = "{$outputDir}/.tmp-{$filename}";
        file_put_contents($tmpPath, $json);
        rename($tmpPath, $filepath);

        return $filename;
    }
}
