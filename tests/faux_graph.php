<?php
declare(strict_types=1);

// Faux Microsoft Graph pour tests/ged.php (serveur PHP intégré) : jeton, site, bibliothèque, delta en deux pages, téléchargement.
// État dans un fichier JSON (FAUX_GRAPH_ETAT) : arborescence et numéro de passage du delta.

$etat = json_decode((string) file_get_contents(getenv('FAUX_GRAPH_ETAT')), true);
$chemin = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$base = 'http://' . $_SERVER['HTTP_HOST'];
$json = static function (int $code, array $d): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
};
// Faux Azure AI Document Intelligence : le scan porte un repère « SCAN-x » qui choisit la réponse
if (preg_match('#^/documentintelligence/documentModels/prebuilt-invoice:analyze$#', $chemin)) {
    if (($_SERVER['HTTP_OCP_APIM_SUBSCRIPTION_KEY'] ?? '') !== 'cle-test') {
        $json(401, ['error' => ['code' => '401', 'message' => 'Access denied due to invalid subscription key.']]);
        return;
    }
    $corps = (string) file_get_contents('php://input');
    $x = preg_match('/SCAN-([A-Z])/', $corps, $m) ? $m[1] : 'Z';
    http_response_code(202);
    header('Operation-Location: ' . $base . '/documentintelligence/documentModels/prebuilt-invoice/analyzeResults/' . $x . '?api-version=2024-11-30');
    return;
}
if (preg_match('#^/documentintelligence/documentModels/prebuilt-invoice/analyzeResults/([A-Z])$#', $chemin, $m)) {
    $res = $etat['ocr'][$m[1]] ?? null;
    $json(200, $res === null ? ['status' => 'failed', 'error' => ['message' => 'document illisible']]
        : ['status' => 'succeeded', 'analyzeResult' => $res]);
    return;
}
if (preg_match('#/oauth2/v2.0/token$#', $chemin)) {
    $json(200, ['access_token' => 'jeton-test', 'expires_in' => 3600]);
    return;
}
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer jeton-test' && !str_starts_with($chemin, '/dl/')) {
    $json(401, ['error' => ['message' => 'jeton absent']]);
    return;
}
if (preg_match('#^/v1.0/sites/ascs.sharepoint.com:/sites/ASCS$#', $chemin)) {
    $json(200, ['id' => 'ascs.sharepoint.com,site-1,web-1']);
    return;
}
if (preg_match('#^/v1.0/sites/[^/]+/drives$#', $chemin)) {
    $json(200, ['value' => [['id' => 'drive-pages', 'name' => 'Pages du site'], ['id' => 'drive-1', 'name' => 'Documents']]]);
    return;
}
if ($chemin === '/v1.0/drives/drive-1/root/delta') {
    $jeton = $_GET['token'] ?? '';
    $pages = $etat['pages'];
    if ($jeton === '') {
        $n = 0;
    } elseif (preg_match('/^p(\d+)$/', $jeton, $m)) {
        $n = (int) $m[1];
    } elseif ($jeton === 'fin') {
        // Après la première lecture complète : changements suivants
        $json(200, ['value' => $etat['changements'], '@odata.deltaLink' => $base . '/v1.0/drives/drive-1/root/delta?token=fin2']);
        return;
    } else {
        $json(200, ['value' => [], '@odata.deltaLink' => $base . '/v1.0/drives/drive-1/root/delta?token=fin2']);
        return;
    }
    $r = ['value' => $pages[$n]];
    if ($n + 1 < count($pages)) {
        $r['@odata.nextLink'] = $base . '/v1.0/drives/drive-1/root/delta?token=p' . ($n + 1);
    } else {
        $r['@odata.deltaLink'] = $base . '/v1.0/drives/drive-1/root/delta?token=fin';
    }
    $json(200, $r);
    return;
}
// Renommage / déplacement (PATCH) et création de dossier (POST children)
if ($_SERVER['REQUEST_METHOD'] === 'PATCH' && preg_match('#^/v1.0/drives/drive-1/items/([^/:]+)$#', $chemin, $m)) {
    $b = json_decode((string) file_get_contents('php://input'), true) ?: [];
    if (in_array($b['name'] ?? '', $etat['noms_pris'] ?? [], true)) {
        $json(409, ['error' => ['code' => 'nameAlreadyExists', 'message' => 'Name already exists']]);
        return;
    }
    file_put_contents(getenv('FAUX_GRAPH_ETAT') . '.patch', json_encode(['id' => $m[1]] + $b) . "\n", FILE_APPEND);
    $json(200, ['id' => $m[1], 'name' => $b['name'], 'parentReference' => $b['parentReference'], 'webUrl' => 'https://ascs.sharepoint.com/' . rawurlencode($b['name']),
        'lastModifiedDateTime' => '2026-12-02T18:00:00Z']);
    return;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('#^/v1.0/drives/drive-1/items/([^/]+)/children$#', $chemin, $m)) {
    $b = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $json(201, ['id' => 'd-cree-' . md5((string) $b['name']), 'name' => $b['name'], 'folder' => ['childCount' => 0], 'webUrl' => 'https://ascs.sharepoint.com/d']);
    return;
}
if (preg_match('#^/v1.0/drives/drive-1/items/([^/]+)/content$#', $chemin, $m)) {
    header('Location: ' . $base . '/dl/' . $m[1], true, 302);
    return;
}
if (preg_match('#^/dl/(.+)$#', $chemin, $m)) {
    $f = $etat['contenus'][rawurldecode($m[1])] ?? null;
    if ($f === null) {
        http_response_code(404);
        return;
    }
    header('Content-Type: application/pdf');
    readfile($f);
    return;
}
$json(404, ['error' => ['message' => 'inconnu : ' . $chemin]]);
