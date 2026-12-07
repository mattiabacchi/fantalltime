<?php
// Filtro dei nomi utente offensivi (aggiunta 3 per l'esame, dicembre 2026). Livello base: un elenco di parole, niente AI.
// L'elenco sta in inc/nomi_vietati.txt. L'anteprima fa lo stesso controllo in ANTEPRIMA_non_caricare/filtro_nomi.js.
// Lo usa solo registra() in api.php: vale per i nomi nuovi, per "Cambia nome utente" e per chi arriva da una sfida.

// Lettere da cambiare prima del confronto: le lettere accentate diventano normali, i numeri diventano lettere
const FILTRO_SOSTITUZIONI = [
    'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'À' => 'a', 'Á' => 'a',
    'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'È' => 'e', 'É' => 'e',
    'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'Ì' => 'i', 'Í' => 'i',
    'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'Ò' => 'o', 'Ó' => 'o',
    'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'Ù' => 'u', 'Ú' => 'u',
    'ç' => 'c', 'ñ' => 'n',
    '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't',
];

// Caratteri che sembrano una l: nella seconda prova di nome_vietato() diventano l
const FILTRO_SEMBRANO_L = ['1' => 'l', 'I' => 'l'];

// "C4ZZ0-Dì" -> "cazzo di": lettere sostituite, tutto minuscolo, quello che non è una lettera diventa uno spazio
function filtro_pulisci(string $nome): string
{
    $nome = strtr($nome, FILTRO_SOSTITUZIONI);
    $nome = strtolower($nome);
    $nome = preg_replace('/[^a-z]+/', ' ', $nome);
    return trim($nome);
}

// "cazzzzo" -> "cazo": le lettere uguali di fila diventano una sola
function filtro_schiaccia(string $testo): string
{
    return preg_replace('/(.)\1+/', '$1', $testo);
}

// Legge inc/nomi_vietati.txt e mette ogni parola nella sua sezione: [dentro], [intere] o [eccezioni]
function filtro_elenco(): array
{
    $elenco = ['dentro' => [], 'intere' => [], 'eccezioni' => []];
    $sezione = '';
    foreach (file(__DIR__ . '/nomi_vietati.txt') ?: [] as $riga) {
        $riga = trim($riga);
        if ($riga === '' || $riga[0] === '#') {
            continue; // riga vuota o commento
        }
        if (preg_match('/^\[(\w+)\]$/', $riga, $m)) {
            $sezione = $m[1]; // comincia una sezione nuova
            continue;
        }
        $parola = str_replace(' ', '', filtro_pulisci($riga));
        if ($parola === '' || !isset($elenco[$sezione])) {
            continue;
        }
        if ($sezione !== 'intere') {
            $parola = filtro_schiaccia($parola); // nelle parole corte le doppie restano ("anno" non deve diventare "ano")
        }
        $elenco[$sezione][] = $parola;
    }
    return $elenco;
}

// Il nome si controlla due volte: com'è scritto, e con i caratteri che sembrano una l cambiati in l
// ("vaffancu10" e "vaffancuIo" diventano "vaffancul0" e "vaffanculo")
function nome_vietato(string $nome): bool
{
    $seconda_versione = strtr($nome, FILTRO_SEMBRANO_L);
    return controlla_nome($nome) || controlla_nome($seconda_versione);
}

// true se il nome contiene una parola vietata
function controlla_nome(string $nome): bool
{
    $elenco = filtro_elenco();
    $pulito = filtro_pulisci($nome);              // "Porco D10" -> "porco dio"
    $parole = explode(' ', $pulito);              // ["porco", "dio"]
    $attaccato = str_replace(' ', '', $pulito);   // "porcodio"

    // 1. parole corte: vietate se sono tutto il nome ("c.u.l.o") o una delle parole del nome ("il culo")
    foreach ($elenco['intere'] as $parola) {
        if ($parola === $attaccato || in_array($parola, $parole, true)) {
            return true;
        }
    }

    // 2. parole lunghe: vietate se sono dentro il nome, dopo aver schiacciato le doppie e tolto le eccezioni
    $schiacciato = filtro_schiaccia($attaccato);
    foreach ($elenco['eccezioni'] as $eccezione) {
        $schiacciato = str_replace($eccezione, '|', $schiacciato);
    }
    foreach ($elenco['dentro'] as $parola) {
        if (str_contains($schiacciato, $parola)) {
            return true;
        }
    }
    return false;
}
