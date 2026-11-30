<?php

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class EncodingTest extends TestCase
{
    private const DOSSIERS = [
        'app',
        'resources/views',
        'resources/js',
        'routes',
        'lang',
    ];

    private const MOTIFS_MOJIBAKE = '/\x{00C3}[\x{00A9}\x{00A8}\x{00A0}\x{00A2}\x{00AA}\x{00AE}\x{00B4}\x{00BB}\x{00A7}\x{20AC}\x{2030}]|\x{00E2}\x{20AC}|\x{00C2}[\x{00AB}\x{00BB}\x{00B0}]|\x{FFFD}/u';

    public function test_les_fichiers_sont_en_utf8_sans_mojibake(): void
    {
        $fautifs = [];
        $racine = dirname(__DIR__, 2);

        foreach (self::DOSSIERS as $dossier) {
            $chemin = $racine.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $dossier);

            if (! is_dir($chemin)) {
                continue;
            }

            $fichiers = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($chemin, FilesystemIterator::SKIP_DOTS)
            );

            foreach ($fichiers as $fichier) {
                if (! $fichier->isFile()) {
                    continue;
                }

                $contenu = file_get_contents($fichier->getPathname());
                $relatif = str_replace($racine.DIRECTORY_SEPARATOR, '', $fichier->getPathname());

                if (! mb_check_encoding($contenu, 'UTF-8')) {
                    $fautifs[] = $relatif.' (UTF-8 invalide)';

                    continue;
                }

                if (preg_match(self::MOTIFS_MOJIBAKE, $contenu) === 1) {
                    $fautifs[] = $relatif.' (mojibake)';
                }
            }
        }

        $this->assertSame([], $fautifs, 'Fichiers fautifs : '.implode(', ', $fautifs));
    }
}
