<?php

namespace App\Services\IA;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiService
{
    private const RETRYABLE_STATUSES = [500, 502, 503, 504];

    private string $apiKey;

    private string $baseUrl;

    /** @var array<int, string> */
    private array $models;

    private int $timeout;

    private int $retries;

    private int $retryDelayMs;

    public function __construct()
    {
        $this->apiKey = (string) config('services.gemini.key', '');
        $this->baseUrl = rtrim((string) config('services.gemini.base_url', ''), '/');
        $this->models = array_values(array_filter(
            (array) config('services.gemini.models', []),
            fn ($model) => is_string($model) && trim($model) !== ''
        ));
        $this->timeout = max(1, (int) config('services.gemini.timeout', 20));
        $this->retries = max(0, (int) config('services.gemini.retries', 1));
        $this->retryDelayMs = max(0, (int) config('services.gemini.retry_delay_ms', 500));
    }

    public function analyzeIntent(string $prompt, array $tools, ?string $systemInstruction = null)
    {
        if ($this->apiKey === '') {
            throw new GeminiApiException(
                'El asistente no está configurado. Falta GEMINI_API_KEY en el entorno de Laravel.',
                503
            );
        }

        if ($this->models === [] || $this->baseUrl === '') {
            throw new GeminiApiException(
                'El asistente no está configurado. Revisá GEMINI_MODELS y la configuración de Gemini.',
                503
            );
        }

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $prompt],
                    ],
                ],
            ],
            'tools' => $tools,
        ];

        if ($systemInstruction !== null) {
            $payload['systemInstruction'] = [
                'parts' => [
                    ['text' => $systemInstruction],
                ],
            ];
        }

        $lastStatus = 503;

        foreach ($this->models as $model) {
            $url = "{$this->baseUrl}/{$model}:generateContent";
            $maxAttempts = 1 + $this->retries;

            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                try {
                    $response = Http::timeout($this->timeout)
                        ->withOptions(['force_ip_resolve' => 'v4'])
                        ->withHeaders([
                            'Content-Type' => 'application/json',
                            'x-goog-api-key' => $this->apiKey,
                        ])
                        ->post($url, $payload);
                } catch (ConnectionException $e) {
                    $lastStatus = 504;

                    Log::warning('Timeout o error de conexión en Gemini API', [
                        'model' => $model,
                        'attempt' => $attempt,
                        'error' => $e->getMessage(),
                    ]);

                    if ($attempt < $maxAttempts) {
                        $this->pauseBeforeRetry();

                        continue;
                    }

                    break;
                }

                if ($response->successful()) {
                    return $response->json();
                }

                $status = $response->status();
                $errorStatus = $response->json('error.status');
                $lastStatus = $status;

                Log::error('Error en Gemini API', [
                    'model' => $model,
                    'attempt' => $attempt,
                    'status' => $status,
                    'provider_status' => $errorStatus,
                ]);

                if (in_array($status, self::RETRYABLE_STATUSES, true)) {
                    if ($attempt < $maxAttempts) {
                        $this->pauseBeforeRetry();

                        continue;
                    }

                    break;
                }

                // Si el modelo fue deprecado o no está disponible, saltamos directo al respaldo
                if ($status === 404) {
                    break;
                }

                throw new GeminiApiException($this->messageForStatus($status), $status);
            }
        }

        throw new GeminiApiException($this->messageForStatus($lastStatus), $lastStatus);
    }

    private function pauseBeforeRetry(): void
    {
        if ($this->retryDelayMs > 0) {
            usleep($this->retryDelayMs * 1000);
        }
    }

    private function messageForStatus(int $status): string
    {
        return match (true) {
            $status === 429 => 'Se alcanzó la cuota disponible de Gemini para este proyecto. Revisá la cuota o facturación del proyecto, o intentá cuando se restablezca.',
            $status === 503 => 'Gemini está temporalmente con mucha demanda. Esperá un momento y volvé a intentarlo.',
            $status === 504 => 'Gemini tardó demasiado en responder. Esperá un momento y volvé a intentarlo.',
            in_array($status, [401, 403], true) => 'Gemini rechazó la API key. Verificá que sea válida y que la API esté habilitada en su proyecto.',
            default => 'Gemini no pudo procesar la solicitud en este momento. Intentá nuevamente más tarde.',
        };
    }
}
