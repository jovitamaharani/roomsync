<?php

class WhatsApp
{
    private $token;
    private $endpoint = 'https://api.fonnte.com/send';

    public function __construct()
    {
        $this->token = $_ENV['FONNTE_TOKEN'] ?? getenv('FONNTE_TOKEN') ?: '';
    }

    public function send($targets, $message, $delay = '8-15')
    {
        if ($this->token === '') {
            return [
                'success' => false,
                'response' => null,
                'error' => 'FONNTE_TOKEN belum dikonfigurasi.',
            ];
        }

        $targetList = is_array($targets) ? $targets : explode(',', (string) $targets);
        $cleanTargets = array_values(array_unique(array_filter(
            array_map([$this, 'normalizePhone'], $targetList)
        )));

        if (empty($cleanTargets)) {
            return [
                'success' => false,
                'response' => null,
                'error' => 'Tidak ada nomor tujuan valid.',
            ];
        }

        // Batasi pengiriman agar hanya ke maksimal 1 nomor saat mode uji coba jika dibutuhkan
        $payload = [
            'target' => implode(',', $cleanTargets),
            'message' => $message,
            'delay' => (string) $delay,
            'countryCode' => '62',
        ];

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => $this->endpoint,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                'Authorization: ' . $this->token,
            ],
        ]);

        $response = curl_exec($curl);
        $curlError = curl_error($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        unset($curl);

        if ($curlError) {
            return [
                'success' => false,
                'response' => null,
                'error' => 'cURL Error: ' . $curlError,
            ];
        }

        $decoded = json_decode((string) $response, true);
        $isOk = ($httpCode >= 200 && $httpCode < 300) && !empty($decoded['status']);

        return [
            'success' => $isOk,
            'response' => $decoded ?? $response,
            'error' => $isOk ? null : ($decoded['reason'] ?? 'Gagal mengirim pesan WhatsApp.'),
        ];
    }

    public function sendToTestGroup($message, $delay = '8-15')
    {
        $rawTargets = $_ENV['WA_TEST_TARGETS'] ?? getenv('WA_TEST_TARGETS') ?: '';
        return $this->send($rawTargets, $message, $delay);
    }

    public function buildOrganizationBookingMessage($bookingInfo)
    {
        $orgName = trim((string) ($bookingInfo['organization_name'] ?? 'Organisasi'));
        $roomName = trim((string) ($bookingInfo['room_name'] ?? '-'));
        $date = trim((string) ($bookingInfo['date'] ?? '-'));
        $startTime = trim((string) ($bookingInfo['start_time'] ?? '-'));
        $endTime = trim((string) ($bookingInfo['end_time'] ?? '-'));
        $purpose = trim((string) ($bookingInfo['purpose'] ?? '-'));

        $openings = [
            "Halo, ada pengajuan peminjaman ruang baru dari *{$orgName}*.",
            "Permisi, menginformasikan pengajuan penggunaan ruang oleh *{$orgName}*.",
            "Halo, terdapat permohonan peminjaman ruangan dari *{$orgName}*.",
            "Info peminjaman ruang baru di RIMORA dari *{$orgName}*.",
        ];

        $closings = [
            "Mohon dicek di sistem RIMORA ya, terima kasih.",
            "Silakan ditinjau melalui dashboard RIMORA. Terima kasih.",
            "Detail pengajuan sudah tercatat di RIMORA. Terima kasih.",
            "Terima kasih, silakan cek menu peminjaman di RIMORA untuk tindak lanjut.",
        ];

        $opening = $openings[array_rand($openings)];
        $closing = $closings[array_rand($closings)];

        // Variasikan sedikit susunan label agar tidak 100% identik antar pengiriman
        $templates = [
            "{$opening}\n\n"
            . "Ruang: *{$roomName}*\n"
            . "Tanggal: {$date}\n"
            . "Jam: {$startTime} - {$endTime} WIB\n"
            . "Keperluan: {$purpose}\n\n"
            . "{$closing}",

            "{$opening}\n\n"
            . "• *Ruangan:* {$roomName}\n"
            . "• *Hari/Tanggal:* {$date}\n"
            . "• *Waktu:* {$startTime} s.d. {$endTime} WIB\n"
            . "• *Agenda:* {$purpose}\n\n"
            . "{$closing}",

            "{$opening}\n\n"
            . "Berikut rinciannya:\n"
            . "- Ruang: {$roomName}\n"
            . "- Tanggal: {$date}\n"
            . "- Pukul: {$startTime} - {$endTime} WIB\n"
            . "- Keperluan: {$purpose}\n\n"
            . "{$closing}",
        ];

        return $templates[array_rand($templates)];
    }

    private function normalizePhone($phone)
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone);
        if ($digits === '' || strlen($digits) < 9) {
            return '';
        }

        if (strpos($digits, '0') === 0) {
            $digits = '62' . substr($digits, 1);
        }

        return $digits;
    }
}