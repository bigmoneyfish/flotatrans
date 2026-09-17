<?php
/**
 * Extrage datele comenzii din textul unui email folosind OpenRouter AI.
 * Returnează array cu datele extrase sau ['error' => '...'].
 */
function gemini_extract_order(string $text, ?string $pdf_base64 = null): array
{
    if (!defined('AI_API_KEY') || AI_API_KEY === 'PUNE_CHEIA_OPENROUTER_AICI') {
        return ['error' => 'Cheia AI API nu este configurată în app/crm_config.php'];
    }

    $prompt = 'Esti un asistent pentru o firma de transport din Romania. '
        . 'Analizeaza emailul urmator si extrage datele comenzii de transport. '
        . 'Returneaza EXCLUSIV un obiect JSON valid (fara markdown, fara explicatii) cu exact aceste campuri: '
        . '"client" (string - numele firmei client), '
        . '"nr_comanda_client" (string - numarul/referinta comenzii clientului), '
        . '"data_cursa" (string - format YYYY-MM-DD, data livrarii/transportului), '
        . '"loc_incarcare" (string - adresa sau localitatea de incarcare), '
        . '"loc_descarcare" (string - adresa sau localitatea de descarcare), '
        . '"ora_incarcare" (string - ora de incarcare, format HH:MM sau text descriptiv), '
        . '"marfa" (string - tipul marfii transportate), '
        . '"pret" (number - valoarea numerica a pretului, fara simbol moneda), '
        . '"moneda" (string - EUR, RON, USD sau alta moneda identificata), '
        . '"observatii" (string - alte informatii relevante). '
        . 'Daca un camp nu poate fi determinat, foloseste null. '
        . 'Nu adauga campuri suplimentare. Raspunde DOAR cu JSON.';

    $user_content = $prompt . "\n\n---\n\n" . mb_substr($text, 0, 8000);

    // OpenRouter nu suportă inline PDF — dacă există PDF, adăugăm o notă în text
    if ($pdf_base64) {
        $user_content .= "\n\n[Nota: emailul contine un atasament PDF cu detalii suplimentare ale comenzii]";
    }

    $payload = [
        'model'       => AI_MODEL,
        'messages'    => [
            ['role' => 'user', 'content' => $user_content]
        ],
        'temperature' => 0.1,
        'max_tokens'  => 1024,
    ];

    $ch = curl_init('https://openrouter.ai/api/v1/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . AI_API_KEY,
            'HTTP-Referer: https://autotransport-nis.ro',
            'X-Title: AutoTransport CRM',
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);

    $response = curl_exec($ch);
    $curl_err  = curl_error($ch);
    curl_close($ch);

    if ($curl_err) {
        return ['error' => 'cURL error: ' . $curl_err];
    }

    $data = json_decode($response, true);
    if (!$data) {
        return ['error' => 'Raspuns invalid de la AI: ' . mb_substr($response, 0, 200)];
    }

    // Eroare API
    if (isset($data['error'])) {
        $raw         = $data['error']['metadata']['raw'] ?? '';
        $msg         = $data['error']['message'] ?? 'Eroare necunoscuta';
        $detail      = $raw ? ' | ' . mb_substr($raw, 0, 200) : '';
        $retry_after = null;
        if (preg_match('/retry.*?(\d+(?:\.\d+)?)s/i', $raw . $msg, $m)) {
            $retry_after = (int)ceil((float)$m[1]);
        }
        return ['error' => $msg . $detail, 'retry_after' => $retry_after];
    }

    $text_resp = $data['choices'][0]['message']['content'] ?? null;
    if (!$text_resp) {
        return ['error' => 'AI nu a returnat text. Raspuns: ' . mb_substr($response, 0, 300)];
    }

    // Curăță markdown dacă modelul îl adaugă
    $text_resp = preg_replace('/^```json\s*|\s*```$/s', '', trim($text_resp));

    $extracted = json_decode($text_resp, true);
    if (!is_array($extracted)) {
        return ['error' => 'Nu s-a putut parsa JSON-ul: ' . mb_substr($text_resp, 0, 200)];
    }

    return $extracted;
}
