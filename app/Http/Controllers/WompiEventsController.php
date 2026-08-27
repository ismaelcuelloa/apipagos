<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WompiEventsController extends Controller
{
    /**
     * API central de eventos Wompi
     * URL pública: https://api.guiasysimulacros.com/wompi/webhook
     * Configura esta URL en dashboard.wompi.co -> Eventos
     *
     * Recibe el webhook y lo reenvía a los 2 backends independientes:
     * - https://meritoconstruyendoexcelencia.com/payments/wompi/webhook
     * - https://guiasysimulacros.com/payments/wompi/webhook
     *
     * Cada backend decide si la orden es suya (por reference). El que no la tiene responde 404 y se ignora.
     * Siempre se responde 200 a Wompi para evitar reintentos.
     */
    public function webhook(Request $request)
    {
        Log::info('===== WOMPI API EVENT RECIBIDO =====', [
            'host' => $request->getHost(),
            'headers' => $request->headers->all(),
            'body' => $request->all(),
            'raw' => $request->getContent(),
        ]);

        $payload = $request->all();
        $rawContent = $request->getContent();
        $reference = $payload['data']['transaction']['reference'] ?? $payload['data']['reference'] ?? 'unknown';
        $event = $payload['event'] ?? 'unknown';

        // Validar firma opcionalmente (si WOMPI_EVENTS_SECRET está configurado)
        $this->validateSignatureIfConfigured($payload);

        $forwardMerito = config('services.wompi.forward_merito', env('FORWARD_URL_MERITO', 'https://meritoconstruyendoexcelencia.com/payments/wompi/webhook'));
        $forwardGuias = config('services.wompi.forward_guias', env('FORWARD_URL_GUIAS', 'https://guiasysimulacros.com/payments/wompi/webhook'));

        $results = [];

        // Reenviar a mérito
        $results['merito'] = $this->forward($forwardMerito, $payload, $rawContent, $reference, $event);

        // Reenviar a guías
        $results['guias'] = $this->forward($forwardGuias, $payload, $rawContent, $reference, $event);

        Log::info('Wompi API proxy completado', [
            'reference' => $reference,
            'event' => $event,
            'results' => $results,
        ]);

        return response()->json([
            'status' => 'ok',
            'api' => 'api.guiasysimulacros.com',
            'reference' => $reference,
            'event' => $event,
            'forwarded' => $results,
        ]);
    }

    protected function validateSignatureIfConfigured(array $payload): void
    {
        $secret = config('services.wompi.events_secret') ?? env('WOMPI_EVENTS_SECRET');

        if (empty($secret)) {
            Log::warning('WOMPI_EVENTS_SECRET no configurado en api.guiasysimulacros.com, saltando validación');
            return;
        }

        $event = $payload['event'] ?? null;
        $signature = $payload['signature'] ?? null;
        $timestamp = $payload['timestamp'] ?? null;

        if (!$event || !$signature || !$timestamp) {
            Log::warning('Payload Wompi incompleto para validar firma', $payload);
            return;
        }

        if ($timestamp > 9999999999) {
            $timestamp = (int)($timestamp / 1000);
        }

        if (abs(time() - (int)$timestamp) > 900) {
            Log::warning('Timestamp Wompi expirado', ['timestamp' => $timestamp]);
            return;
        }

        $properties = $signature['properties'] ?? [];
        $transaction = $payload['data']['transaction'] ?? [];
        $concatenated = '';
        foreach ($properties as $prop) {
            $name = str_replace('transaction.', '', $prop);
            $concatenated .= $transaction[$name] ?? '';
        }

        $expected = hash('sha256', $concatenated . $timestamp . $secret);
        $received = $signature['checksum'] ?? '';

        if (!hash_equals($expected, $received)) {
            Log::warning('Firma Wompi inválida en api proxy', [
                'expected' => $expected,
                'received' => $received,
            ]);
            // No bloqueamos, solo logueamos - los backends validarán de nuevo
        } else {
            Log::info('Firma Wompi válida en api proxy');
        }
    }

    protected function forward(string $url, array $payload, string $rawContent, string $reference, string $event): array
    {
        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'X-Forwarded-By' => 'api.guiasysimulacros.com',
                    'X-Wompi-Event' => $event,
                    'X-Wompi-Reference' => $reference,
                ])
                ->withBody($rawContent, 'application/json')
                ->post($url);

            return [
                'success' => $response->successful(),
                'status' => $response->status(),
                'body' => $response->json() ?? $response->body(),
            ];
        } catch (\Throwable $e) {
            Log::error("Error reenviando a {$url}", ['error' => $e->getMessage(), 'reference' => $reference]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function health(Request $request)
    {
        return response()->json([
            'status' => 'ok',
            'api' => 'api.guiasysimulacros.com',
            'message' => 'API de eventos Wompi activa',
            'host' => $request->getHost(),
            'wompi_events_url' => 'https://api.guiasysimulacros.com/wompi/webhook',
            'forwards' => [
                'merito' => config('services.wompi.forward_merito', env('FORWARD_URL_MERITO')),
                'guias' => config('services.wompi.forward_guias', env('FORWARD_URL_GUIAS')),
            ],
            'timestamp' => now(),
        ]);
    }

    public function test(Request $request)
    {
        return $this->health($request);
    }
}
