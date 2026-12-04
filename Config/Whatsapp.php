<?php

class WhatsApp
{
    private $token;
    private $endpoint = 'https://api.fonnte.com/send';

    public function __construct()
    {
        $this->token = $_ENV['FONNTE_TOKEN'] ?? getenv('FONNTE_TOKEN') ?: '';
    }

    public function send($targets, $message, $delay = '2-5')
    {
        if ($this->token === '') {
            return [
                'success' => false,
                'response' => null,
                'error' => 'FONNTE_TOKEN belum dikonfigurasi.',
            ];
        }

        $targetList = is_array($targets) ? $targets : explode(',', (string) $targets);
        $cleanTargets = array_filter(array_map([$this, 'normalizePhone'], $targetList));

        if (empty($cleanTargets)) {
            return [
                'success' => false,
                'response' => null,
                'error' => 'Tidak ada nomor tujuan valid.',
            ];
        }

        $payload = [
            'target' => implode(',', $cleanTargets),
            'message' => $message,
            'delay' => $delay,
            'countryCode' => '62',
        ];

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => $this->endpoint,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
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

    public function sendToTestGroup($message, $delay = '2-5')
    {
        $rawTargets = $_ENV['WA_TEST_TARGETS'] ?? getenv('WA_TEST_TARGETS') ?: '';
        return $this->send($rawTargets, $message, $delay);
    }

    public function buildOrganizationBookingMessage($bookingInfo)
    {
        $orgName = $bookingInfo['organization_name'] ?? 'Organisasi';
        $roomName = $bookingInfo['room_name'] ?? '-';
        $date = $bookingInfo['date'] ?? '-';
        $startTime = $bookingInfo['start_time'] ?? '-';
        $endTime = $bookingInfo['end_time'] ?? '-';
        $purpose = $bookingInfo['purpose'] ?? '-';

        return "*[RIMORA JTI - Notifikasi Peminjaman Ruang]*\n\n"
            . "Terdapat peminjaman ruang baru oleh organisasi:\n"
            . "• *Organisasi:* {$orgName}\n"
            . "• *Ruang:* {$roomName}\n"
            . "• *Tanggal:* {$date}\n"
            . "• *Waktu:* {$startTime} - {$endTime} WIB\n"
            . "• *Keperluan:* {$purpose}\n\n"
            . "_Pesan otomatis dari sistem RIMORA JTI._";
    }

    private function normalizePhone($phone)
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone);
        if ($digits === '' || strlen($digits) < 9) {
            return '';
        }
        return $digits;
    }
}