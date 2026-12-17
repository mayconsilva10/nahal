<?php

namespace App\Support\Admin;

/**
 * Lê os erros do log do Laravel para o admin. Lê só o fim do arquivo (nunca o arquivo todo), separa as entradas
 * pelo cabeçalho "[data] ambiente.NIVEL: mensagem" e devolve as mais recentes primeiro.
 */
class LaravelLogReader
{
    /**
     * Níveis do Monolog, do mais grave para o mais leve.
     */
    public const LEVELS = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];

    private const HEADER = '/^\[(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})[^\]]*\] [\w-]+\.([A-Z]+): /';

    public function __construct(
        private ?string $directory = null,
        private int $maxBytes = 1_048_576,
        private int $maxDetailsLength = 6000,
    ) {}

    /**
     * Arquivo de log lido: o do dia pedido (canal "daily"), senão o laravel.log, senão o diário mais recente.
     */
    public function file(?string $date = null): ?string
    {
        $directory = $this->directory ?? storage_path('logs');

        if ($date !== null && is_file($daily = $directory.DIRECTORY_SEPARATOR.'laravel-'.$date.'.log')) {
            return $daily;
        }

        if (is_file($single = $directory.DIRECTORY_SEPARATOR.'laravel.log')) {
            return $single;
        }

        $dailyFiles = glob($directory.DIRECTORY_SEPARATOR.'laravel-*.log') ?: [];
        rsort($dailyFiles);

        return $dailyFiles[0] ?? null;
    }

    /**
     * Entradas do fim do log, filtradas por nível e dia, da mais recente para a mais antiga.
     *
     * @return list<array{date: string, time: string, level: string, message: string, details: string}>
     */
    public function entries(?string $level = null, ?string $date = null, int $limit = 100): array
    {
        $file = $this->file($date);

        if ($file === null) {
            return [];
        }

        $entries = [];
        $current = null;

        foreach (preg_split('/\r?\n/', $this->tail($file)) as $line) {
            if (preg_match(self::HEADER, $line, $matches) === 1) {
                if ($current !== null) {
                    $entries[] = $current;
                }

                $current = [
                    'date' => $matches[1],
                    'time' => $matches[2],
                    'level' => strtolower($matches[3]),
                    'message' => mb_strimwidth(substr($line, strlen($matches[0])), 0, 500, '…'),
                    'details' => '',
                ];

                continue;
            }

            if ($current !== null && mb_strlen($current['details']) < $this->maxDetailsLength) {
                $current['details'] = mb_substr(ltrim($current['details']."\n".$line, "\n"), 0, $this->maxDetailsLength);
            }
        }

        if ($current !== null) {
            $entries[] = $current;
        }

        $filtered = array_filter($entries, fn (array $entry): bool => ($level === null || $entry['level'] === $level)
            && ($date === null || $entry['date'] === $date));

        return array_slice(array_reverse(array_values($filtered)), 0, $limit);
    }

    /**
     * Últimos bytes do arquivo, começando numa linha inteira.
     */
    private function tail(string $file): string
    {
        $size = (int) filesize($file);
        $handle = fopen($file, 'rb');

        if ($handle === false) {
            return '';
        }

        $offset = max(0, $size - $this->maxBytes);
        fseek($handle, $offset);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        if ($offset > 0 && ($firstBreak = strpos($content, "\n")) !== false) {
            $content = substr($content, $firstBreak + 1);
        }

        return $content;
    }
}
