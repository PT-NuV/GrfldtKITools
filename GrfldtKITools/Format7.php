<?php

/**
 * Grfldt KI Tools für IPSView – Unterstützung für das Format von IPSView 7 (natives JSON, schemaVersion 1).
 *
 * Lesen geht immer. Geändert wird nur über die IPSViewAPI von IPSView (Modul "IPSViewAPI", Präfix IPSV):
 * Das Modul bereitet die Änderung vor (eigene Befehle und Operationen, Komfort wie "ref:", "icon:", Prüfung der
 * Verweise, Layout-Hinweise), legt eine Sicherung an und speichert dann mit IPSV_ReplaceView. Die API prüft dabei
 * das Schema, sperrt die Ansicht kurz und erkennt über die Revision gleichzeitige Änderungen.
 *
 * Teil des Moduls "Grfldt KI Tools für IPSView" (MIT-Lizenz), siehe module.php.
 */

if (!class_exists('GKTApiException')) {
    // Fehler der IPSViewAPI mit Fehlercode und JSON-Pointer
    class GKTApiException extends Exception
    {
        public $apiCode = '';
        public $apiPath = null;
        public $apiRevision = null;
    }
}

trait GKTFormat7
{
    private static $API_MODULE_ID = '{50C5613E-0586-49AB-AE0A-034909945A71}';

    // Elementtypen im Format 7 (laut Schema der IPSViewAPI)
    private static $V7_CONTROL_TYPES = [
        'IPSAssociationButton', 'IPSAssociationImage', 'IPSButton', 'IPSCheckBox', 'IPSContinuousButton',
        'IPSContinuousImage', 'IPSCustomControl', 'IPSDoorIPButton', 'IPSDoorIPImage', 'IPSDoorIPMedia', 'IPSFlowLine',
        'IPSFlowText', 'IPSHTMLBox', 'IPSImage', 'IPSImageButton', 'IPSLongPressButton', 'IPSLongPressImage', 'IPSMarquee',
        'IPSMedia', 'IPSMediaStream', 'IPSMenuButton', 'IPSMenuContainer', 'IPSMenuImage', 'IPSPopupButton',
        'IPSPopupImage', 'IPSProgressbar', 'IPSRGBBox', 'IPSRGBButton', 'IPSRGBSlider', 'IPSRangeButton', 'IPSRangeImage',
        'IPSRangeSlider', 'IPSScriptButton', 'IPSScriptImage', 'IPSShadow', 'IPSShapeCircle', 'IPSShapeLineH',
        'IPSShapeLineV', 'IPSShapeRect', 'IPSSlider', 'IPSSwitch', 'IPSTextBox', 'IPSToggleButton', 'IPSToggleImage',
        'IPSTxtLabel', 'IPSUrlImage', 'IPSValueButton', 'IPSValueImage', 'IPSVarLabel', 'IPSViewContainer', 'IPSWebView',
        'IPSWidgetCiePicker', 'IPSWidgetCircleRangeSlider', 'IPSWidgetCircleSlider', 'IPSWidgetColor', 'IPSWidgetGauge',
        'IPSWidgetIPSViewChart', 'IPSWidgetMediaChart', 'IPSWidgetMessages', 'IPSWidgetPieChart',
        'IPSWidgetRGBCircleSlider', 'IPSWidgetTileVisu', 'IPSWidgetTimer', 'IPSWidgetWeekplan'
    ];

    // Umbenannte Typen: alter Name (6.5) => neuer Name (7)
    private static $V7_RENAMED_TYPES = [
        'IPSInlineButton' => 'IPSMenuButton', 'IPSInlineImage' => 'IPSMenuImage', 'IPSInlinePage' => 'IPSMenuContainer',
        'IPSDetailButton' => 'IPSPopupButton', 'IPSDetailImage' => 'IPSPopupImage'
    ];

    // Strukturfelder eines Elements; alle anderen Schlüssel gehören unter "properties"
    private static $V7_STRUCT_KEYS = [
        'type', 'objectId', 'objectIdIdent', 'name', 'remote', 'scriptVars', 'widgetVars', 'associations',
        'objectIdMappings', 'alternateObjectIdMappings', 'longPressObjectIdMappings', 'publicBindings', 'sizeWidth',
        'sizeHeight', 'positionX', 'positionY', 'font', 'controlId', 'parentControlId', 'controlName', 'index', 'expanded',
        'layer', 'visibility', 'zoomFactor', 'selected', 'properties', 'compatibility'
    ];

    // Vom Modul verwaltete Felder eines Elements
    private static $V7_MANAGED_KEYS = ['type', 'controlId', 'controlName', 'index'];

    // Felder unter "properties", die auf Seiten verweisen (Menü-, Popup-, Long-Press- und Türsprechstellen-Ziele)
    private static $V7_PAGE_REF_KEYS = [
        'containerMain', 'containerHeader', 'containerMenu', 'containerNavigation', 'containerDetail', 'containerContent',
        'containerInfo', 'containerPopup', 'containerDetailMenu', 'containerFooter', 'popupPageName', 'longPressPageName',
        'alternatePageName', 'doorIpClickPageName', 'doorIpEstablishedPageName', 'doorIpIncomingPageName'
    ];

    // Containertyp (properties.containerType eines IPSMenuContainer) => Zielfeld eines Menü-Buttons
    private static $V7_CONTAINER_KEY = [
        1 => 'containerMain', 2 => 'containerHeader', 3 => 'containerMenu', 4 => 'containerNavigation',
        5 => 'containerDetail', 6 => 'containerContent', 7 => 'containerInfo', 8 => 'containerPopup',
        9 => 'containerDetailMenu', 10 => 'containerFooter'
    ];

    // Bildfelder unter "properties"
    private static $V7_IMAGE_KEYS = ['image', 'imageOn', 'imageOff', 'standardImage', 'staticImage', 'thumbImage'];

    // Objekt-IDs unter "properties"
    private static $V7_OBJECT_KEYS = ['objectId', 'longPressObjectId', 'upperValueObjectId', 'onDownId', 'onPressedId', 'onReleaseId'];

    // Texte unter "properties", in denen copyControls/copyPage mit replaceText ersetzt
    private static $V7_TEXT_KEYS = ['text', 'textOn', 'textOff', 'prefix', 'suffix', 'staticText', 'standardText'];

    // Farbobjekte an Seiten (Strings mit "#RRGGBB" werden umgewandelt)
    private static $V7_PAGE_COLOR_KEYS = ['pageColor', 'gridLineColor', 'gridBlockBackColor', 'gridBlockBorderColor'];

    private static $V7_PAGE_TYPES_NEW = ['standard', 'popup', 'alternateMain'];

    // Seitenart im Format 7 => Kennzeichen im Format 6.5 (für die Layout-Prüfung)
    private static $V7_PAGE_FLAGS = [
        'main' => 'IsMainPage', 'popup' => 'IsPopup', 'standard' => 'IsInline', 'alternateMain' => 'IsAlternateMain',
        'alternate' => 'IsAlternatePage', 'folder' => 'IsFolder', 'customControl' => 'IsCustomControl',
        'customFolder' => 'IsCustomFolder'
    ];

    // Geschützte View-Einstellungen (setView)
    private static $V7_VIEW_PROTECTED = ['id', 'nextControlId', 'authPassword'];

    // Erlaubte Felder unter "properties" je Elementtyp (aus den Schemas der IPSViewAPI, je Aufruf zwischengespeichert)
    private static $v7AllowedProps = [];

    // In dieser Anweisung gesetzte Felder unter "properties": spl_object_id => [Element, [Schlüssel => true]]
    private $v7SetProps = [];

    // ---------------------------------------------------------------------------------------------
    // IPSViewAPI

    // Instanz der IPSViewAPI (0 = nicht vorhanden bzw. nicht aktiv)
    private function ApiInstance(): int
    {
        if (!function_exists('IPSV_ReplaceView') || !IPS_ModuleExists(self::$API_MODULE_ID)) {
            return 0;
        }
        foreach (IPS_GetInstanceListByModuleID(self::$API_MODULE_ID) as $id) {
            if (IPS_GetInstance($id)['InstanceStatus'] === 102) {
                return $id;
            }
        }
        return 0;
    }

    private function ApiInfo(): array
    {
        $id = $this->ApiInstance();
        $out = ['available' => $id > 0, 'instance' => $id];
        if ($id > 0) {
            try {
                $out['version'] = IPS_GetLibrary(IPS_GetModule(self::$API_MODULE_ID)['LibraryID'])['Version'];
            } catch (Throwable $e) {
                // Version ist nur eine Information
            }
            $out['use'] = 'Ansichten im Format 7 werden mit den gewohnten Befehlen bearbeitet; gespeichert wird über die '
                . 'IPSViewAPI (Schema-Prüfung, Sperre, Revision). Doku der API: {"cmd":"apiDoc","topic":"overview"}';
        } else {
            $out['use'] = 'IPSViewAPI nicht gefunden: Ansichten im Format 7 lassen sich nur lesen. Ansichten im Format 6.5 '
                . 'bearbeitet das Modul wie bisher selbst. Die IPSViewAPI gibt es im Module Store (Bundle at.brownson.ipsviewapi, '
                . 'derzeit Kanal Testing, Symcon 10); danach eine Instanz anlegen.';
        }
        return $out;
    }

    // Ruft eine Funktion der IPSViewAPI auf und liefert "data" (Arrays). Fehler werden als GKTApiException geworfen.
    private function ApiCall(string $function, ...$args)
    {
        $inst = $this->ApiInstance();
        if ($inst === 0) {
            throw new Exception('Für Ansichten im Format von IPSView 7 wird zum Ändern die IPSViewAPI gebraucht '
                . '(Module Store: at.brownson.ipsviewapi, aktive Instanz). Lesen geht auch ohne.');
        }
        $raw = call_user_func($function, $inst, ...$args);
        $r = json_decode((string) $raw, true);
        if (!is_array($r)) {
            throw new Exception('IPSViewAPI: unerwartete Antwort von ' . $function . '.');
        }
        if (empty($r['success'])) {
            $code = (string) ($r['code'] ?? 'API_ERROR');
            $msg = 'IPSViewAPI ' . $function . ': ' . $code . ' – ' . ($r['error'] ?? 'Fehler')
                . (isset($r['path']) ? ' (JSON-Pointer "' . $r['path'] . '")' : '');
            if ($code === 'REVISION_CONFLICT') {
                $msg .= '. Die Ansicht wurde inzwischen geändert; nichts gespeichert. Neu lesen und die Änderung erneut vorbereiten.';
            } elseif ($code === 'VIEW_BUSY') {
                $msg .= '. Die Ansicht ist gerade gesperrt; nichts gespeichert. Gleich noch einmal versuchen.';
            } elseif ($code === 'SCHEMA_VALIDATION_FAILED' && ($r['path'] ?? '') === '/properties' && stripos((string) ($r['error'] ?? ''), 'license') !== false) {
                $msg .= '. Nichts gespeichert. Die Ansicht stammt von einer frühen Version des Designers 7 und speichert die Lizenzangaben '
                    . 'noch an einer Stelle, die die IPSViewAPI ablehnt. Abhilfe: Ansicht einmal im aktuellen IPSView Designer öffnen, '
                    . 'speichern und den Designer schließen, dann erneut versuchen.';
            } elseif ($code === 'SCHEMA_VALIDATION_FAILED' || $code === 'MODEL_VALIDATION_FAILED') {
                $msg .= '. Nichts gespeichert. Für das Format siehe {"cmd":"apiDoc","topic":"..."} (z. B. schema/page-entry oder controls/index).';
            }
            $e = new GKTApiException($msg);
            $e->apiCode = $code;
            $e->apiPath = $r['path'] ?? null;
            $e->apiRevision = $r['revision'] ?? null;
            throw $e;
        }
        return $r['data'] ?? null;
    }

    private function ApiDoc(string $topic): array
    {
        $data = $this->ApiCall('IPSV_GetDocumentation', $topic === '' ? 'overview' : $topic);
        return is_array($data) ? $data : ['content' => $data];
    }

    // ---------------------------------------------------------------------------------------------
    // Laden und Speichern

    // Liefert [Ansicht, Revision]. Die Revision ist wie bei der API sha256 der gespeicherten JSON-Bytes.
    private function LoadView7(int $viewID): array
    {
        if (!IPS_MediaExists($viewID) || IPS_GetMedia($viewID)['MediaType'] !== 0) {
            throw new Exception('#' . $viewID . ' ist keine IPSView-Ansicht.');
        }
        $raw = base64_decode(IPS_GetMediaContent($viewID));
        $view = json_decode($raw);
        if (!is_object($view) || !isset($view->schemaVersion, $view->pages) || !is_array($view->pages)) {
            throw new Exception('Ansicht #' . $viewID . ' ist nicht im Format von IPSView 7.');
        }
        if (!isset($view->properties) || !is_object($view->properties)) {
            $view->properties = new stdClass();
        }
        if (!isset($view->images) || !is_array($view->images)) {
            $view->images = [];
        }
        return [$view, 'sha256:' . hash('sha256', $raw)];
    }

    private function IsView7(int $viewID): bool
    {
        return IPS_MediaExists($viewID) && IPS_GetMedia($viewID)['MediaType'] === 0 && $this->ViewFormat($viewID) === '7';
    }

    private function EncodeView7(object $view): string
    {
        $json = json_encode($view, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new Exception('Ansicht kann nicht gespeichert werden: ' . json_last_error_msg());
        }
        return $json;
    }

    // Speichert über die API (ReplaceView mit Revision); liefert die neue Revision
    private function SaveView7(int $viewID, string $json, string $revision): string
    {
        $data = $this->ApiCall('IPSV_ReplaceView', $viewID, $json, $revision);
        return (string) ($data['revision'] ?? '');
    }

    // Sicherung anlegen, über die API speichern; scheitert das Speichern, wird die Sicherung wieder entfernt
    private function BackupAndSave7(int $viewID, string $original, object $view, string $revision, string $note): array
    {
        if ($this->ApiInstance() === 0) {
            $this->ApiCall('IPSV_ReplaceView'); // wirft die Meldung "IPSViewAPI fehlt"
        }
        $json = $this->EncodeView7($view);
        $backup = $this->CreateBackup($viewID, $original, $note);
        try {
            $rev = $this->SaveView7($viewID, $json, $revision);
        } catch (Throwable $e) {
            if (IPS_MediaExists($backup)) {
                IPS_DeleteMedia($backup, true);
            }
            throw $e;
        }
        $this->RememberState($viewID);
        return ['backup' => $backup, 'revision' => $rev, 'saved' => true, 'savedVia' => 'IPSViewAPI', 'cacheReset' => $this->ResetClientCache()];
    }

    // ---------------------------------------------------------------------------------------------
    // Lesen

    private function Outline7(int $viewID, $pageName): array
    {
        [$view, $rev] = $this->LoadView7($viewID);
        $r = function ($v) {
            return is_numeric($v) ? round((float) $v, 1) : $v;
        };
        $pages = [];
        foreach ($view->pages as $p) {
            if ($pageName !== null && ($p->pageName ?? '') !== $pageName) {
                continue;
            }
            $ctrls = [];
            foreach ($p->controls ?? [] as $c) {
                $pr = (isset($c->properties) && is_object($c->properties)) ? $c->properties : new stdClass();
                $label = (string) ($pr->text ?? $pr->textOn ?? $pr->staticText ?? '');
                $id = (int) ($c->objectId ?? 0);
                if ($id > 0 && IPS_ObjectExists($id)) {
                    $label = trim($label . ' {' . IPS_GetName(IPS_GetParent($id)) . '/' . IPS_GetName($id) . '}');
                }
                $row = [$c->controlId ?? null, $c->type ?? '?', $id, $r($c->positionX ?? 0), $r($c->positionY ?? 0),
                    $r($c->sizeWidth ?? 0), $r($c->sizeHeight ?? 0), $label];
                $targets = $this->PageTargets7($c);
                if ($targets) {
                    $row[] = $targets;
                }
                $ctrls[] = $row;
            }
            $pages[] = [
                'pageName' => $p->pageName ?? '', 'pageTitle' => $p->pageTitle ?? '', 'pageType' => $p->pageType ?? '',
                'width' => $p->width ?? null, 'height' => $p->height ?? null,
                'backgroundImage' => $p->backgroundImage ?? 0, 'backgroundLayout' => $p->backgroundLayout ?? '',
                'controls' => $ctrls
            ];
        }
        $images = [];
        foreach ($view->images as $img) {
            $images[] = ['hash' => $img->imageHash ?? null, 'w' => $img->width ?? null, 'h' => $img->height ?? null];
        }
        $pr = $view->properties;
        $out = [
            'view' => ['id' => $viewID, 'format' => '7', 'name' => $pr->name ?? '', 'width' => $pr->width ?? null,
                'height' => $pr->height ?? null, 'hardware' => $pr->hardware ?? '', 'orientation' => $pr->orientation ?? '',
                'nextControlId' => $this->NextControlId7($view), 'revision' => $rev, 'editable' => $this->ApiInstance() > 0],
            'columns' => ['controlId', 'type', 'objectId', 'X', 'Y', 'W', 'H', 'Text {Parent/Objekt}', 'Seitenziele'],
            'pages' => $pages,
            'images' => $images
        ];
        $ext = $this->ExternalChange($viewID, $view);
        if ($ext !== null) {
            $out['externalChange'] = $ext;
        }
        return $out;
    }

    private function GetControls7(int $viewID, string $pageName, array $items): array
    {
        [$view, $rev] = $this->LoadView7($viewID);
        $page = $this->FindPage7($view, $pageName);
        $result = [];
        foreach ($page->controls ?? [] as $c) {
            if (!$items || in_array($c->controlId ?? null, $items, true)) {
                $result[] = $c;
            }
        }
        return ['controls' => $result, 'revision' => $rev];
    }

    private function GetPage7(int $viewID, string $pageName): object
    {
        [$view, $rev] = $this->LoadView7($viewID);
        $page = clone $this->FindPage7($view, $pageName);
        $page->controls = count($page->controls ?? []) . ' Elemente';
        $page->revision = $rev;
        return $page;
    }

    private function GetView7(int $viewID, array $keys): array
    {
        [$view, $rev] = $this->LoadView7($viewID);
        $out = [];
        foreach ($view as $k => $v) {
            if (in_array($k, ['pages', 'images'], true) || strpos($k, 'License') === 0) {
                continue;
            }
            if ($keys && !in_array($k, $keys, true)) {
                continue;
            }
            if ($k === 'properties' && is_object($v)) {
                $v = clone $v;
                unset($v->authPassword);
            }
            $out[$k] = $v;
        }
        $out['revision'] = $rev;
        return $out;
    }

    // ---------------------------------------------------------------------------------------------
    // Ändern

    private function Apply7(int $viewID, array $ops, bool $dryRun, bool $force, string $note): array
    {
        if (!$ops) {
            throw new Exception('Keine Operationen angegeben (ops).');
        }
        if (!$dryRun && $this->ApiInstance() === 0) {
            $this->ApiCall('IPSV_ReplaceView'); // Meldung: IPSViewAPI fehlt
        }
        $original = IPS_GetMediaContent($viewID);
        [$view, $revision] = $this->LoadView7($viewID);
        $external = $this->ExternalChange($viewID, $view);
        $refs = [];
        $log = [];
        $touched = [];
        $this->v7SetProps = [];
        foreach ($ops as $n => $op) {
            try {
                $log[] = $this->ApplyOp7($view, $op, $refs, $touched);
            } catch (Throwable $e) {
                throw new Exception('Operation ' . ($n + 1) . ' (' . ($op['op'] ?? '?') . '): ' . $e->getMessage());
            }
        }
        $this->Reindex7($view, array_keys($touched));
        $this->UpdateUsedIDs7($view);
        $view->properties->nextControlId = $this->NextControlId7($view);
        $problems = array_merge($this->Validate7($view), $this->CheckSetProps7());
        if ($problems && !$force) {
            throw new Exception('Prüfung fehlgeschlagen, nichts gespeichert: ' . implode(' | ', array_slice($problems, 0, 25)));
        }
        $result = ['format' => '7', 'refs' => $refs, 'log' => $log, 'warnings' => $problems, 'saved' => false];
        $hints = $this->Hints7($view, array_keys($touched));
        if ($hints) {
            $result['hints'] = $hints;
        }
        if ($external !== null) {
            $result['externalChange'] = $external;
        }
        if ($dryRun) {
            $result['schemaChecked'] = false;
            $result['note'] = 'Probelauf: Die Schema-Prüfung der IPSViewAPI läuft erst beim Speichern.';
            return $result;
        }
        return array_merge($result, $this->BackupAndSave7($viewID, $original, $view, $revision, $note), ['schemaChecked' => true]);
    }

    private function ApplyOp7(object $view, array $op, array &$refs, array &$touched): string
    {
        if (($op['op'] ?? '') !== 'addImage') {
            $op = $this->ResolveRefs($op, $refs);
        }
        foreach (['page', 'to', 'from', 'name'] as $k) {
            if (isset($op[$k]) && is_string($op[$k])) {
                $touched[$op[$k]] = true;
            }
        }
        switch ($op['op'] ?? '') {
            case 'setView':
                foreach ($this->RequireArray($op, 'values') as $k => $v) {
                    if (strpos($k, 'styles.') === 0) {
                        if (!isset($view->styles) || !is_object($view->styles)) {
                            $view->styles = new stdClass();
                        }
                        $sk = substr($k, 7);
                        if ($v === null) {
                            unset($view->styles->$sk);
                        } else {
                            $view->styles->$sk = (is_string($v) && isset($v[0]) && $v[0] === '#') ? $this->ColorObj7($v) : $this->ToJsonValue($v);
                        }
                        continue;
                    }
                    if (in_array($k, self::$V7_VIEW_PROTECTED, true)) {
                        throw new Exception('Einstellung "' . $k . '" ist geschützt.');
                    }
                    if ($v === null) {
                        unset($view->properties->$k);
                    } else {
                        $view->properties->$k = $this->ToJsonValue($v);
                    }
                }
                return 'Ansicht geändert';

            case 'addPage':
                $name = $this->RequireString($op, 'name');
                if ($this->FindPage7($view, $name, false)) {
                    throw new Exception('Seite "' . $name . '" gibt es schon.');
                }
                $kind = $op['kind'] ?? 'standard';
                if (!in_array($kind, self::$V7_PAGE_TYPES_NEW, true)) {
                    throw new Exception('Seitenart "' . $kind . '" wird nicht unterstützt (standard, popup, alternateMain).');
                }
                $page = new stdClass();
                $page->parentName = '';
                $page->pageName = $name;
                $page->pageTitle = (string) ($op['title'] ?? $name);
                $page->pageType = $kind;
                $page->position = $this->MaxPosition7($view) + 10;
                if ($kind === 'popup') {
                    $page->width = (float) ($op['width'] ?? 400);
                    $page->height = (float) ($op['height'] ?? 300);
                } else {
                    $page->width = (float) ($op['width'] ?? $view->properties->width ?? 0);
                    $page->height = (float) ($op['height'] ?? $view->properties->height ?? 0);
                }
                $page->controls = [];
                $page->matchingProfiles = [];
                foreach ($op['values'] ?? [] as $k => $v) {
                    $this->SetPageValue7($page, $k, $v);
                }
                $view->pages[] = $page;
                return 'Seite "' . $name . '" angelegt (' . $kind . ')';

            case 'setPage':
                $page = $this->FindPage7($view, $this->RequireString($op, 'page'));
                foreach ($this->RequireArray($op, 'values') as $k => $v) {
                    $this->SetPageValue7($page, $k, $v);
                }
                return 'Seite "' . $page->pageName . '" geändert';

            case 'renamePage':
                $page = $this->FindPage7($view, $this->RequireString($op, 'page'));
                $old = $page->pageName;
                $new = $this->RequireString($op, 'to');
                if ($this->FindPage7($view, $new, false)) {
                    throw new Exception('Seite "' . $new . '" gibt es schon.');
                }
                $page->pageName = $new;
                $count = $this->ReplacePageReferences7($view, $old, $new);
                return 'Seite umbenannt, ' . $count . ' Verweise angepasst';

            case 'deletePage':
                $name = $this->RequireString($op, 'page');
                $page = $this->FindPage7($view, $name);
                if (($page->pageType ?? '') === 'main') {
                    throw new Exception('Die Hauptseite kann nicht gelöscht werden.');
                }
                $view->pages = array_values(array_filter($view->pages, function ($p) use ($name) {
                    return ($p->pageName ?? '') !== $name;
                }));
                return 'Seite "' . $name . '" gelöscht';

            case 'addControls':
                $page = $this->FindPage7($view, $this->RequireString($op, 'page'));
                $controls = $page->controls ?? [];
                $added = [];
                foreach ($this->RequireArray($op, 'controls') as $def) {
                    $ref = $def['ref'] ?? null;
                    unset($def['ref']);
                    $c = $this->BuildControl7($view, $def);
                    $controls[] = $c;
                    $page->controls = $controls; // gleich eintragen, damit die nächste ID frei ist
                    $added[] = $c->controlId;
                    if ($ref !== null) {
                        $refs[$ref] = $c->controlId;
                    }
                }
                return count($added) . ' Elemente angelegt (' . implode(',', $added) . ')';

            case 'updateControls':
                $page = $this->FindPage7($view, $this->RequireString($op, 'page'));
                $updates = $op['updates'] ?? [];
                if (isset($op['items'])) {
                    foreach ($this->ResolveItems7($page, $op['items']) as $item) {
                        $updates[] = ['item' => $item, 'values' => $op['values'] ?? []];
                    }
                }
                $n = 0;
                foreach ($updates as $u) {
                    $c = $this->FindControl7($page, (int) $u['item']);
                    foreach ($u['values'] ?? [] as $k => $v) {
                        $this->SetControlValue7($c, (string) $k, $v);
                    }
                    $this->NormalizeChart7($c);
                    $n++;
                }
                return $n . ' Elemente geändert';

            case 'deleteControls':
                $page = $this->FindPage7($view, $this->RequireString($op, 'page'));
                $items = $this->ResolveItems7($page, $op['items'] ?? []);
                $before = count($page->controls ?? []);
                $page->controls = array_values(array_filter($page->controls ?? [], function ($c) use ($items) {
                    return !in_array($c->controlId ?? null, $items, true);
                }));
                return ($before - count($page->controls)) . ' Elemente gelöscht';

            case 'moveControls':
                $page = $this->FindPage7($view, $this->RequireString($op, 'page'));
                $items = $this->ResolveItems7($page, $op['items'] ?? []);
                foreach ($page->controls ?? [] as $c) {
                    if (in_array($c->controlId ?? null, $items, true)) {
                        $this->Shift7($c, (float) ($op['dx'] ?? 0), (float) ($op['dy'] ?? 0));
                    }
                }
                return count($items) . ' Elemente verschoben';

            case 'transferControls':
                $from = $this->FindPage7($view, $this->RequireString($op, 'from'));
                $to = $this->FindPage7($view, $this->RequireString($op, 'to'));
                $items = $this->ResolveItems7($from, $op['items'] ?? []);
                $keep = [];
                $dest = $to->controls ?? [];
                $n = 0;
                foreach ($from->controls ?? [] as $c) {
                    if (in_array($c->controlId ?? null, $items, true)) {
                        $this->Shift7($c, (float) ($op['dx'] ?? 0), (float) ($op['dy'] ?? 0));
                        $dest[] = $c;
                        $n++;
                    } else {
                        $keep[] = $c;
                    }
                }
                $from->controls = $keep;
                $to->controls = $dest;
                return $n . ' Elemente von "' . $from->pageName . '" nach "' . $to->pageName . '" übertragen';

            case 'copyControls':
                $from = $this->FindPage7($view, $this->RequireString($op, 'from'));
                $to = $this->FindPage7($view, (string) ($op['to'] ?? $from->pageName));
                $items = $this->ResolveItems7($from, $op['items'] ?? []);
                $new = [];
                foreach ($from->controls ?? [] as $c) {
                    if (in_array($c->controlId ?? null, $items, true)) {
                        $copy = $this->CopyControl7($view, $c, $op);
                        $this->Shift7($copy, (float) ($op['dx'] ?? 0), (float) ($op['dy'] ?? 0));
                        $dest = $to->controls ?? [];
                        $dest[] = $copy;
                        $to->controls = $dest;
                        $new[] = $copy->controlId;
                    }
                }
                if (isset($op['ref'])) {
                    $refs[$op['ref']] = $new;
                }
                return count($new) . ' Elemente nach "' . $to->pageName . '" kopiert (' . implode(',', $new) . ')';

            case 'copyPage':
                $src = $this->FindPage7($view, $this->RequireString($op, 'page'));
                $name = $this->RequireString($op, 'to');
                if ($this->FindPage7($view, $name, false)) {
                    throw new Exception('Seite "' . $name . '" gibt es schon.');
                }
                if (($src->pageType ?? '') === 'main') {
                    throw new Exception('Die Hauptseite kann nicht kopiert werden.');
                }
                $page = json_decode(json_encode($src));
                $page->pageName = $name;
                $page->pageTitle = isset($op['title']) ? (string) $op['title'] : $this->ReplaceTexts((string) ($src->pageTitle ?? $name), $op);
                $page->position = $this->MaxPosition7($view) + 10;
                $page->controls = [];
                $view->pages[] = $page; // vorher eintragen, damit die neuen IDs frei sind
                $new = [];
                foreach ($src->controls ?? [] as $c) {
                    $copy = $this->CopyControl7($view, $c, $op);
                    $page->controls[] = $copy;
                    $new[] = $copy->controlId;
                }
                return 'Seite "' . $src->pageName . '" als "' . $name . '" kopiert (' . count($new) . ' Elemente'
                    . ($new ? ', ' . min($new) . '–' . max($new) : '') . ')';

            case 'addImage':
                $hash = $this->AddImage7($view, $op);
                if (isset($op['ref'])) {
                    $refs[$op['ref']] = $hash;
                }
                return 'Bild eingefügt (Kennung ' . $hash . ')';

            case 'setBackground':
                $page = $this->FindPage7($view, $this->RequireString($op, 'page'));
                $hash = isset($op['hash']) ? (int) $op['hash'] : $this->AddImage7($view, $op);
                $layout = $op['layout'] ?? 'Center';
                if (!in_array($layout, self::BACKGROUND_LAYOUTS, true)) {
                    throw new Exception('Unbekanntes Hintergrund-Layout "' . $layout . '".');
                }
                $page->backgroundImage = $hash;
                $page->backgroundLayout = $layout;
                return 'Hintergrund von "' . $page->pageName . '" gesetzt (Kennung ' . $hash . ')';

            default:
                throw new Exception('Unbekannte Operation "' . ($op['op'] ?? '') . '".');
        }
    }

    private function BuildControl7(object $view, array $def): object
    {
        $type = (string) ($def['type'] ?? $def['Type'] ?? '');
        unset($def['type'], $def['Type']);
        if (isset(self::$V7_RENAMED_TYPES[$type])) {
            $type = self::$V7_RENAMED_TYPES[$type];
        }
        if (!in_array($type, self::$V7_CONTROL_TYPES, true)) {
            throw new Exception('Unbekannter Elementtyp "' . $type . '" (Format 7). Liste: {"cmd":"describe"} unter format7.controlTypes.');
        }
        // Komfort: Seiten-Container, Menü- und Popup-Ziele
        if ($type === 'IPSMenuContainer') {
            if (isset($def['container'])) {
                $def['properties.containerType'] = $this->ContainerTypeValue($def['container']);
            }
            if (isset($def['page'])) {
                $def['properties.pageName'] = (string) $def['page'];
            }
            unset($def['container'], $def['page']);
        }
        if ($type === 'IPSMenuButton' || $type === 'IPSMenuImage') {
            if (isset($def['page'])) {
                $key = self::$V7_CONTAINER_KEY[$this->ContainerTypeValue($def['target'] ?? 'content')];
                $def['properties.' . $key] = (string) $def['page'];
            }
            unset($def['page'], $def['target']);
        }
        if ($type === 'IPSPopupButton' || $type === 'IPSPopupImage') {
            if (isset($def['page'])) {
                $def['properties.popupPageName'] = (string) $def['page'];
            }
            unset($def['page']);
        }
        $c = new stdClass();
        $c->type = $type;
        $c->objectId = 0;
        $c->properties = new stdClass();
        $c->sizeWidth = 100;
        $c->sizeHeight = 40;
        $c->positionX = 0;
        $c->positionY = 0;
        // Erst die ganzen Objekte (properties, font, ...), dann Punkt-Pfade und Kurzformen
        uksort($def, function ($a, $b) {
            return (strpos($a, '.') !== false) <=> (strpos($b, '.') !== false);
        });
        foreach ($def as $k => $v) {
            $this->SetControlValue7($c, (string) $k, $v);
        }
        $this->NormalizeChart7($c);
        $id = $this->NextControlId7($view);
        $c->controlId = $id;
        $c->controlName = preg_replace('/^IPS/', '', $type) . $id;
        $c->index = 0;
        $c->layer = $c->layer ?? 2;
        $c->visibility = $c->visibility ?? 0;
        return $c;
    }

    // Setzt ein Feld eines Elements. Schlüssel: Strukturfeld (positionX, objectId, font, properties, ...), Punkt-Pfad
    // ("properties.textColor", "font.fontSize", "remote.visible.objectId") oder Kurzform (alles andere = properties.<Schlüssel>).
    // null entfernt den Wert.
    private function SetControlValue7(object $c, string $k, $v): void
    {
        if (in_array($k, self::$V7_MANAGED_KEYS, true)) {
            throw new Exception('"' . $k . '" wird vom Modul verwaltet.');
        }
        if (strpos($k, '.') === false && !in_array($k, self::$V7_STRUCT_KEYS, true)) {
            $k = 'properties.' . $k;
        }
        if (strpos($k, '.') !== false) {
            $parts = explode('.', $k);
            $parent = array_shift($parts);
            if (!in_array($parent, ['properties', 'font', 'remote', 'scriptVars', 'widgetVars', 'objectIdMappings',
                'alternateObjectIdMappings', 'longPressObjectIdMappings', 'publicBindings'], true) || !$parts || in_array('', $parts, true)) {
                throw new Exception('Unbekannter Pfad "' . $k . '" (möglich: properties.<Schlüssel>, font.<Schlüssel>, remote.<…>, scriptVars.<…>, widgetVars.<…>).');
            }
            if ($parent === 'properties' && count($parts) === 1 && $v !== null) {
                $v = $this->PropValue7($parts[0], $v);
            }
            if ($parent === 'properties' && $v !== null) {
                $this->NoteSetProp7($c, $parts[0]);
            }
            if ($parent === 'font' && ($parts[0] ?? '') === 'fontSize' && $v !== null && (!is_numeric($v) || (float) $v <= 0)) {
                throw new Exception('"font.fontSize" muss eine Zahl größer 0 sein.');
            }
            $obj = (isset($c->$parent) && is_object($c->$parent)) ? $c->$parent : new stdClass();
            $this->SetPath7($obj, $parts, $v);
            if ($parent !== 'properties' && count((array) $obj) === 0) {
                unset($c->$parent);
            } else {
                $c->$parent = $obj;
            }
            return;
        }
        if ($v === null) {
            if (in_array($k, ['properties', 'sizeWidth', 'sizeHeight', 'positionX', 'positionY'], true)) {
                throw new Exception('"' . $k . '" ist Pflicht und kann nicht entfernt werden.');
            }
            unset($c->$k);
            return;
        }
        if (in_array($k, ['sizeWidth', 'sizeHeight', 'positionX', 'positionY'], true)) {
            if (!is_numeric($v)) {
                throw new Exception('"' . $k . '" muss eine Zahl sein.');
            }
            $c->$k = $v + 0;
            return;
        }
        if ($k === 'objectId') {
            $c->objectId = $this->ObjectRef7($v);
            return;
        }
        if ($k === 'layer') {
            if (!in_array((int) $v, [1, 2, 3, 4], true)) {
                throw new Exception('layer muss 1 (Hintergrund), 2 (Mitte), 3 (Vordergrund) oder 4 (Overlay) sein.');
            }
            $c->layer = (int) $v;
            return;
        }
        if ($k === 'properties') {
            if (!is_array($v) && !is_object($v)) {
                throw new Exception('"properties" muss ein Objekt sein.');
            }
            $obj = new stdClass();
            foreach ((array) $v as $pk => $pv) {
                if ($pv !== null) {
                    $obj->$pk = $this->PropValue7((string) $pk, $pv);
                    $this->NoteSetProp7($c, (string) $pk);
                }
            }
            $c->properties = $obj;
            return;
        }
        if ($k === 'associations') {
            if (!is_array($v)) {
                throw new Exception('"associations" muss eine Liste sein.');
            }
            $list = [];
            foreach (array_values($v) as $i => $a) {
                $a = (array) $a;
                if (isset($a['image'])) {
                    $a['image'] = $this->ImageRef($a['image']);
                }
                foreach (['textColor', 'backColor'] as $ck) {
                    if (isset($a[$ck]) && is_string($a[$ck])) {
                        $a[$ck] = $this->ColorObj7($a[$ck]);
                    }
                }
                if (!array_key_exists('index', $a)) {
                    $a['index'] = $i;
                }
                if (!array_key_exists('value', $a)) {
                    throw new Exception('Zuordnung ' . ($i + 1) . ' ohne "value".');
                }
                $list[] = $this->ToJsonValue($a);
            }
            $c->associations = $list;
            return;
        }
        $c->$k = $this->ToJsonValue($v);
    }

    // Wert eines Felds unter "properties": Bilder ("icon:Name", "ref:" schon aufgelöst), Objekt-IDs prüfen
    private function PropValue7(string $key, $v)
    {
        if (in_array($key, self::$V7_IMAGE_KEYS, true)) {
            return $this->ImageRef($v);
        }
        if (in_array($key, self::$V7_OBJECT_KEYS, true)) {
            return $this->ObjectRef7($v);
        }
        if ($key === 'containerType') {
            return $this->ContainerTypeValue($v);
        }
        return $this->ToJsonValue($v);
    }

    private function NoteSetProp7(object $c, string $key): void
    {
        $id = spl_object_id($c);
        $this->v7SetProps[$id][0] = $c;
        $this->v7SetProps[$id][1][$key] = true;
    }

    // Erlaubte Felder unter "properties" für einen Elementtyp laut Schema der IPSViewAPI (null = unbekannt)
    private function AllowedProps7(string $type): ?array
    {
        if (array_key_exists($type, self::$v7AllowedProps)) {
            return self::$v7AllowedProps[$type];
        }
        $allowed = null;
        try {
            $doc = $this->ApiCall('IPSV_GetDocumentation', 'schema/controls/' . $type);
            $schema = json_decode((string) ($doc['content'] ?? ''), true);
            foreach ((array) ($schema['allOf'] ?? []) as $part) {
                if (isset($part['properties']['properties']['properties']) && is_array($part['properties']['properties']['properties'])) {
                    $allowed = array_merge($allowed ?? [], array_keys($part['properties']['properties']['properties']));
                }
            }
        } catch (Throwable $e) {
            $allowed = null; // ohne API bzw. ohne Schema keine Prüfung
        }
        self::$v7AllowedProps[$type] = $allowed;
        return $allowed;
    }

    // Felder, die in dieser Anweisung unter "properties" gesetzt wurden, aber für den Elementtyp nicht vorgesehen sind.
    // Die IPSViewAPI speichert solche Felder ohne Fehler, IPSView beachtet sie aber nicht (meist Tippfehler).
    private function CheckSetProps7(): array
    {
        $problems = [];
        if ($this->ApiInstance() === 0) {
            return $problems;
        }
        foreach ($this->v7SetProps as [$c, $keys]) {
            $type = (string) ($c->type ?? '');
            $allowed = $this->AllowedProps7($type);
            if ($allowed === null) {
                continue;
            }
            foreach (array_keys($keys) as $k) {
                if (!in_array($k, $allowed, true) && isset($c->properties) && property_exists($c->properties, $k)) {
                    $problems[] = ($c->controlId ?? 'neu') . ' ' . $type . ': properties.' . $k . ' gibt es für diesen Typ nicht '
                        . '(IPSView würde es nicht beachten; Feldnamen: {"cmd":"apiDoc","topic":"schema/controls/' . $type . '"}, '
                        . 'mit force trotzdem speichern)';
                }
            }
        }
        $this->v7SetProps = [];
        return $problems;
    }

    private function ObjectRef7($v): int
    {
        $v = (int) $v;
        if ($v > 0 && !IPS_ObjectExists($v)) {
            throw new Exception('Objekt #' . $v . ' gibt es nicht.');
        }
        return $v;
    }

    private function SetPath7(object $obj, array $parts, $v): void
    {
        $key = array_shift($parts);
        if (!$parts) {
            if ($v === null) {
                unset($obj->$key);
            } else {
                $obj->$key = $this->ToJsonValue($v);
            }
            return;
        }
        if (!isset($obj->$key) || !is_object($obj->$key)) {
            if ($v === null) {
                return;
            }
            $obj->$key = new stdClass();
        }
        $this->SetPath7($obj->$key, $parts, $v);
        if (count((array) $obj->$key) === 0) {
            unset($obj->$key);
        }
    }

    // Farbe für Farbobjekte (Seiten, Styles, Zuordnungen): "#RRGGBB"/"#AARRGGBB" oder Objekt
    private function ColorObj7($v): object
    {
        if (is_array($v) || is_object($v)) {
            return $this->ToJsonValue((array) $v);
        }
        $legacy = $this->Color($v); // prüft und zerlegt den Hex-Wert
        return (object) ['alpha' => $legacy->A, 'red' => $legacy->R, 'green' => $legacy->G, 'blue' => $legacy->B,
            'gradientType' => 0, 'gradientPattern' => '12'];
    }

    private function SetPageValue7(object $page, string $k, $v): void
    {
        if (in_array($k, ['controls', 'pageName'], true)) {
            throw new Exception('"' . $k . '" kann hier nicht gesetzt werden.');
        }
        if ($k === 'pageType' && ($v === 'main' || ($page->pageType ?? '') === 'main')) {
            throw new Exception('Die Hauptseite lässt sich so nicht ändern.');
        }
        if ($v === null) {
            unset($page->$k);
            return;
        }
        if ($k === 'backgroundLayout' && !in_array($v, self::BACKGROUND_LAYOUTS, true)) {
            throw new Exception('Unbekanntes Hintergrund-Layout "' . $v . '".');
        }
        if ($k === 'gridCellWidth') {
            $v = (string) $v;
        }
        if ($k === 'pageImage' || $k === 'backgroundImage') {
            $v = $this->ImageRef($v);
        }
        if (in_array($k, self::$V7_PAGE_COLOR_KEYS, true)) {
            $page->$k = $this->ColorObj7($v);
            return;
        }
        $page->$k = $this->ToJsonValue($v);
    }

    // Diagramme brauchen properties.objectId; ohne zeigt IPSView nur den Platzhalter
    private function NormalizeChart7(object $c): void
    {
        if (!in_array($c->type ?? '', ['IPSWidgetIPSViewChart', 'IPSWidgetMediaChart', 'IPSWidgetPieChart'], true)) {
            return;
        }
        $id = (int) ($c->objectId ?? 0);
        if (!isset($c->properties) || !is_object($c->properties)) {
            $c->properties = new stdClass();
        }
        if ((int) ($c->properties->objectId ?? 0) === 0 && $id > 0) {
            $c->properties->objectId = $id;
        }
    }

    private function CopyControl7(object $view, object $c, array $op): object
    {
        $copy = json_decode(json_encode($c));
        $ids = [];
        foreach ((array) ($op['replaceIds'] ?? []) as $old => $newID) {
            $ids[(int) $old] = (int) $newID;
        }
        $map = function ($v) use ($ids) {
            return (int) ($ids[(int) $v] ?? $v);
        };
        if (isset($copy->objectId)) {
            $copy->objectId = $map($copy->objectId);
        }
        $pr = (isset($copy->properties) && is_object($copy->properties)) ? $copy->properties : new stdClass();
        foreach (self::$V7_OBJECT_KEYS as $k) {
            if (isset($pr->$k) && is_numeric($pr->$k)) {
                $pr->$k = $map($pr->$k);
            }
        }
        foreach (array_merge(self::$V7_TEXT_KEYS, self::$V7_PAGE_REF_KEYS) as $k) {
            if (isset($pr->$k) && is_string($pr->$k)) {
                $pr->$k = $this->ReplaceTexts($pr->$k, $op);
            }
        }
        if (($copy->type ?? '') === 'IPSMenuContainer' && isset($pr->pageName) && is_string($pr->pageName)) {
            $pr->pageName = $this->ReplaceTexts($pr->pageName, $op);
        }
        if (isset($copy->remote) && is_object($copy->remote)) {
            foreach ($copy->remote as $r) {
                if (is_object($r) && isset($r->objectId) && is_numeric($r->objectId)) {
                    $r->objectId = $map($r->objectId);
                }
            }
        }
        foreach (['objectIdMappings', 'alternateObjectIdMappings', 'longPressObjectIdMappings'] as $mk) {
            if (isset($copy->$mk) && is_object($copy->$mk)) {
                foreach ($copy->$mk as $from => $to) {
                    $copy->$mk->$from = $map($to);
                }
            }
        }
        if (isset($copy->associations) && is_array($copy->associations)) {
            foreach ($copy->associations as $a) {
                if (is_object($a) && isset($a->text) && is_string($a->text)) {
                    $a->text = $this->ReplaceTexts($a->text, $op);
                }
            }
        }
        foreach (array_merge([(int) ($copy->objectId ?? 0)], array_map(function ($k) use ($pr) {
            return (int) ($pr->$k ?? 0);
        }, self::$V7_OBJECT_KEYS)) as $oid) {
            if ($oid > 0 && !IPS_ObjectExists($oid)) {
                throw new Exception('Objekt #' . $oid . ' gibt es nicht.');
            }
        }
        $id = $this->NextControlId7($view);
        $copy->controlId = $id;
        $copy->controlName = preg_replace('/^IPS/', '', $copy->type ?? 'Control') . $id;
        unset($copy->selected, $copy->parentControlId);
        $this->NormalizeChart7($copy);
        // Die neue ID gleich als belegt merken (Kopie ist noch nicht in einer Seite)
        $view->properties->nextControlId = $id + 1;
        return $copy;
    }

    private function Shift7(object $c, float $dx, float $dy): void
    {
        if (!is_numeric($c->positionX ?? 0) || !is_numeric($c->positionY ?? 0)) {
            throw new Exception('Element ' . ($c->controlId ?? '?') . ': Position ist verschlüsselt (Demo-Lizenz) und kann nicht geändert werden.');
        }
        $c->positionX = (float) ($c->positionX ?? 0) + $dx;
        $c->positionY = (float) ($c->positionY ?? 0) + $dy;
    }

    private function AddImage7(object $view, array $op): int
    {
        // Bild wie im Format 6.5 einlesen und prüfen (gleiche Bildkennung), dann im Format 7 ablegen
        $tmp = (object) ['Images' => []];
        $hash = $this->AddImage($tmp, $op);
        foreach ($view->images as $img) {
            if ((int) ($img->imageHash ?? 0) === $hash) {
                return $hash;
            }
        }
        if (!$tmp->Images) {
            throw new Exception('Bild konnte nicht übernommen werden.');
        }
        $i = $tmp->Images[0];
        // imageType -1 wie bei den vom Designer umgestellten Bildern
        $view->images[] = (object) ['imageData' => $i->ImageData, 'imageHash' => $hash, 'imageType' => -1, 'height' => $i->Height, 'width' => $i->Width];
        return $hash;
    }

    // ---------------------------------------------------------------------------------------------
    // Hilfsfunktionen

    private function FindPage7(object $view, string $name, bool $required = true): ?object
    {
        foreach ($view->pages as $p) {
            if (($p->pageName ?? null) === $name) {
                return $p;
            }
        }
        if ($required) {
            $names = array_map(function ($p) {
                return $p->pageName ?? '?';
            }, $view->pages);
            throw new Exception('Seite "' . $name . '" nicht gefunden. Vorhanden: ' . implode(', ', $names));
        }
        return null;
    }

    private function FindControl7(object $page, int $controlId): object
    {
        foreach ($page->controls ?? [] as $c) {
            if ((int) ($c->controlId ?? -1) === $controlId) {
                return $c;
            }
        }
        throw new Exception('Element ' . $controlId . ' auf Seite "' . ($page->pageName ?? '?') . '" nicht gefunden.');
    }

    private function ResolveItems7(object $page, $items): array
    {
        if ($items === 'all') {
            return array_map(function ($c) {
                return $c->controlId ?? null;
            }, $page->controls ?? []);
        }
        if (!is_array($items) || !$items) {
            throw new Exception('Keine Elemente angegeben (items).');
        }
        $ids = array_map('intval', $items);
        foreach ($ids as $id) {
            $this->FindControl7($page, $id);
        }
        return $ids;
    }

    // Freie Control-ID: größer als jede vorhandene und als properties.nextControlId
    private function NextControlId7(object $view): int
    {
        $max = (int) ($view->properties->nextControlId ?? 1) - 1;
        foreach ($view->pages as $p) {
            foreach ($p->controls ?? [] as $c) {
                $max = max($max, (int) ($c->controlId ?? 0));
            }
        }
        return max(1, $max + 1);
    }

    private function MaxPosition7(object $view): int
    {
        $max = 0;
        foreach ($view->pages as $p) {
            $max = max($max, (int) ($p->position ?? 0));
        }
        return $max;
    }

    private function Reindex7(object $view, array $pageNames): void
    {
        foreach ($view->pages as $p) {
            if (in_array($p->pageName ?? '', $pageNames, true) && isset($p->controls) && is_array($p->controls)) {
                foreach ($p->controls as $i => $c) {
                    $c->index = $i;
                }
            }
        }
    }

    private function UpdateUsedIDs7(object $view): void
    {
        if (!isset($view->UsedIDs) || !is_object($view->UsedIDs)) {
            return;
        }
        foreach ($view->pages as $p) {
            foreach ($p->controls ?? [] as $c) {
                $id = (int) ($c->objectId ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $key = (string) $id;
                $writes = in_array($c->type ?? '', self::WRITING_TYPES, true);
                $view->UsedIDs->$key = (isset($view->UsedIDs->$key) && $view->UsedIDs->$key) || $writes;
            }
        }
    }

    // Seitenziele eines Elements (für outline und Prüfung)
    private function PageTargets7(object $c): array
    {
        $out = [];
        $pr = (isset($c->properties) && is_object($c->properties)) ? $c->properties : null;
        if ($pr === null) {
            return $out;
        }
        foreach (self::$V7_PAGE_REF_KEYS as $k) {
            if (isset($pr->$k) && is_string($pr->$k) && $pr->$k !== '') {
                $out[$k] = $pr->$k;
            }
        }
        if (($c->type ?? '') === 'IPSMenuContainer' && !empty($pr->pageName)) {
            $out['pageName'] = $pr->pageName;
        }
        return $out;
    }

    private function ReplacePageReferences7(object $view, string $old, string $new): int
    {
        $n = 0;
        $walk = function ($node) use (&$walk, $old, $new, &$n) {
            if (!is_object($node) && !is_array($node)) {
                return;
            }
            foreach ($node as $k => $v) {
                if (is_string($v) && $v === $old && preg_match('/page|param/i', (string) $k)) {
                    if (is_object($node)) {
                        $node->$k = $new;
                    }
                    $n++;
                } elseif (is_object($v)) {
                    $walk($v);
                }
            }
        };
        foreach ($view->pages as $p) {
            if (($p->parentName ?? '') === $old) {
                $p->parentName = $new;
                $n++;
            }
            if (isset($p->actions) && is_object($p->actions)) {
                $walk($p->actions);
            }
            foreach ($p->controls ?? [] as $c) {
                $pr = (isset($c->properties) && is_object($c->properties)) ? $c->properties : null;
                if ($pr === null) {
                    continue;
                }
                foreach (self::$V7_PAGE_REF_KEYS as $k) {
                    if (($pr->$k ?? null) === $old) {
                        $pr->$k = $new;
                        $n++;
                    }
                }
                if (($c->type ?? '') === 'IPSMenuContainer' && ($pr->pageName ?? null) === $old) {
                    $pr->pageName = $new;
                    $n++;
                }
            }
        }
        if (($view->properties->alternatePage ?? null) === $old) {
            $view->properties->alternatePage = $new;
            $n++;
        }
        if (isset($view->editor) && is_object($view->editor)) {
            $walk($view->editor);
        }
        return $n;
    }

    // Eigene Prüfung vor dem Speichern (Verweise auf Seiten, Bilder, Symcon-Objekte, eindeutige IDs).
    // Das Schema prüft die IPSViewAPI beim Speichern.
    private function Validate7(object $view): array
    {
        $problems = [];
        $pageNames = [];
        $mainCount = 0;
        foreach ($view->pages as $p) {
            $name = (string) ($p->pageName ?? '');
            if ($name === '') {
                $problems[] = 'Seite ohne pageName';
            } elseif (isset($pageNames[$name])) {
                $problems[] = 'Seite "' . $name . '" doppelt';
            }
            $pageNames[$name] = true;
            if (($p->pageType ?? '') === 'main') {
                $mainCount++;
            }
        }
        $hashes = [0 => true, -1 => true];
        foreach ($view->images as $img) {
            $hashes[(int) ($img->imageHash ?? 0)] = true;
        }
        $imageOk = function ($v) use ($hashes) {
            $v = (int) $v;
            return isset($hashes[$v]) || ($v > 0 && $v < self::ICON_LIMIT);
        };
        $controlIds = [];
        foreach ($view->pages as $p) {
            $pn = (string) ($p->pageName ?? '');
            $type = (string) ($p->pageType ?? '');
            if ($type === 'standard' && (int) ($p->resizeOption ?? 0) === 1) {
                $problems[] = 'Seite "' . $pn . '": Standardseiten dürfen resizeOption 1 nicht verwenden (für Container-Anpassung 2)';
            }
            if ($type === 'alternateMain' && ($p->conditionWidth ?? '') === '' && ($p->conditionHeight ?? '') === ''
                && ($p->conditionConfig ?? '') === '' && ($p->conditionClientProfile ?? '') === '') {
                $problems[] = 'Seite "' . $pn . '": alternative Hauptseite braucht conditionWidth, conditionHeight oder conditionConfig';
            }
            if (in_array($type, ['standard', 'popup', 'alternateMain'], true) && ((float) ($p->width ?? 0) <= 0 || (float) ($p->height ?? 0) <= 0)) {
                $problems[] = 'Seite "' . $pn . '": Größe fehlt (width/height)';
            }
            foreach (['backgroundImage', 'pageImage'] as $k) {
                if (!empty($p->$k) && !$imageOk($p->$k)) {
                    $problems[] = 'Seite "' . $pn . '": Bild ' . $p->$k . ' (' . $k . ') fehlt';
                }
            }
            if (!empty($p->parentName) && !isset($pageNames[$p->parentName])) {
                $problems[] = 'Seite "' . $pn . '": Elternseite "' . $p->parentName . '" fehlt';
            }
            foreach ($p->controls ?? [] as $c) {
                $where = $pn . '/' . ($c->controlId ?? '?');
                $ctype = (string) ($c->type ?? '');
                if (!in_array($ctype, self::$V7_CONTROL_TYPES, true)) {
                    $problems[] = $where . ': unbekannter Typ ' . $ctype;
                }
                $cid = (int) ($c->controlId ?? 0);
                if ($cid > 0) {
                    if (isset($controlIds[$cid])) {
                        $problems[] = $where . ': controlId doppelt (auch ' . $controlIds[$cid] . ')';
                    }
                    $controlIds[$cid] = $pn;
                }
                $pr = (isset($c->properties) && is_object($c->properties)) ? $c->properties : new stdClass();
                $oid = (int) ($c->objectId ?? 0);
                if ($oid > 0 && !IPS_ObjectExists($oid)) {
                    $problems[] = $where . ': Objekt #' . $oid . ' fehlt';
                }
                foreach (self::$V7_OBJECT_KEYS as $k) {
                    $x = (int) ($pr->$k ?? 0);
                    if ($x > 0 && $x !== $oid && !IPS_ObjectExists($x)) {
                        $problems[] = $where . ': Objekt #' . $x . ' (properties.' . $k . ') fehlt';
                    }
                }
                foreach ($this->PageTargets7($c) as $k => $target) {
                    if ($target[0] !== '$' && !isset($pageNames[$target])) {
                        $problems[] = $where . ': Zielseite "' . $target . '" (' . $k . ') fehlt';
                    }
                }
                foreach (self::$V7_IMAGE_KEYS as $k) {
                    if (isset($pr->$k) && (int) $pr->$k > 0 && !$imageOk($pr->$k)) {
                        $problems[] = $where . ': Bild ' . $pr->$k . ' (' . $k . ') fehlt';
                    }
                }
                foreach ($c->associations ?? [] as $a) {
                    $img = (int) ($a->image ?? 0);
                    if ($img > 0 && !$imageOk($img)) {
                        $problems[] = $where . ': Bild ' . $img . ' fehlt (Zuordnung "' . ($a->text ?? ($a->value ?? '?')) . '")';
                    }
                }
            }
        }
        if ($mainCount !== 1) {
            $problems[] = 'Es muss genau eine Hauptseite geben (gefunden: ' . $mainCount . ')';
        }
        return $problems;
    }

    // Layout-Hinweise: die Prüfung des Formats 6.5 auf einer Übersetzung der Ansicht
    private function Hints7(object $view, array $touchedPages): array
    {
        $hints = $this->Hints($this->LegacyView7($view), $touchedPages);
        foreach ($view->pages as $p) {
            if (!in_array($p->pageName ?? '', $touchedPages, true)) {
                continue;
            }
            foreach ($p->controls ?? [] as $c) {
                $pr = (isset($c->properties) && is_object($c->properties)) ? $c->properties : new stdClass();
                foreach (self::$V7_IMAGE_KEYS as $k) {
                    $v = (int) ($pr->$k ?? 0);
                    if ($v > 0 && $v < self::ICON_LIMIT) {
                        $hints[] = $p->pageName . '/' . ($c->controlId ?? '?') . ': internes Icon ' . $v
                            . ' – im Format 7 noch nicht erprobt, im Client kontrollieren';
                        break;
                    }
                }
            }
        }
        return $hints;
    }

    private function LegacyView7(object $view): object
    {
        $lv = new stdClass();
        $lv->Width = $view->properties->width ?? 0;
        $lv->Height = $view->properties->height ?? 0;
        $lv->Pages = [];
        $legacyTypes = array_flip(self::$V7_RENAMED_TYPES);
        foreach ($view->pages as $p) {
            $lp = new stdClass();
            $lp->PageName = $p->pageName ?? '';
            $flag = self::$V7_PAGE_FLAGS[$p->pageType ?? ''] ?? null;
            if ($flag !== null) {
                $lp->$flag = true;
            }
            $lp->PopupWidth = $p->width ?? 0;
            $lp->PopupHeight = $p->height ?? 0;
            $lp->Controls = [];
            foreach ($p->controls ?? [] as $c) {
                $pr = (isset($c->properties) && is_object($c->properties)) ? $c->properties : new stdClass();
                $l = new stdClass();
                $l->Type = $legacyTypes[$c->type ?? ''] ?? ($c->type ?? '');
                $l->ID = (int) ($c->objectId ?? 0);
                $l->ItemID = $c->controlId ?? null;
                $l->LocationX = $c->positionX ?? 0;
                $l->LocationY = $c->positionY ?? 0;
                $l->Width = $c->sizeWidth ?? 0;
                $l->Height = $c->sizeHeight ?? 0;
                $l->ItemLayer = $c->layer ?? 2;
                $l->Font = (object) ['Size' => (float) ($c->font->fontSize ?? 0), 'isBold' => !empty($c->font->fontBold)];
                $l->Text1 = (string) ($pr->text ?? $pr->textOn ?? '');
                $l->AutoSize = !empty($pr->autoSize);
                if (isset($pr->textAlign)) {
                    $l->TextAlign = $pr->textAlign;
                }
                if (isset($pr->valueDisplayType)) {
                    $l->Step = $pr->valueDisplayType;
                }
                if (!empty($c->associations) && is_array($c->associations)) {
                    $l->Associations = array_map(function ($a) {
                        return (object) ['Text' => (string) ($a->text ?? '')];
                    }, $c->associations);
                }
                if (property_exists($pr, 'valueActivated')) {
                    $l->ValueSelected = $pr->valueActivated;
                }
                if (in_array($c->type ?? '', ['IPSWidgetIPSViewChart', 'IPSWidgetMediaChart', 'IPSWidgetPieChart'], true)) {
                    $l->Widget = (object) ['objectid' => (string) ($pr->objectId ?? '')];
                }
                $lp->Controls[] = $l;
            }
            $lv->Pages[] = $lp;
        }
        return $lv;
    }

    // ---------------------------------------------------------------------------------------------
    // Sicherungen, Vergleich, neue Ansicht

    private function Restore7(int $viewID, int $backupID): array
    {
        $old = $this->LoadBackup($viewID, $backupID);
        if (!isset($old->schemaVersion)) {
            throw new Exception('Sicherung #' . $backupID . ' ist im Format 6.5, die Ansicht inzwischen im Format 7. '
                . 'Zurückspielen geht so nicht; ggf. die Sicherung im Designer öffnen und neu speichern.');
        }
        $original = IPS_GetMediaContent($viewID);
        [$view, $revision] = $this->LoadView7($viewID);
        if ($this->ApiInstance() === 0) {
            $this->ApiCall('IPSV_ReplaceView');
        }
        $json = base64_decode(IPS_GetMediaContent($backupID));
        $safety = $this->CreateBackup($viewID, $original, 'Zurückspielen von #' . $backupID);
        try {
            $rev = $this->SaveView7($viewID, $json, $revision);
        } catch (Throwable $e) {
            if (IPS_MediaExists($safety)) {
                IPS_DeleteMedia($safety, true);
            }
            throw $e;
        }
        $this->RememberState($viewID);
        return ['restored' => $backupID, 'backupOfPrevious' => $safety, 'revision' => $rev, 'savedVia' => 'IPSViewAPI',
            'cacheReset' => $this->ResetClientCache()];
    }

    private function Diff7(int $viewID, int $backupID, $pageName): array
    {
        $old = $this->LoadBackup($viewID, $backupID);
        [$new] = $this->LoadView7($viewID);
        if (!isset($old->schemaVersion)) {
            throw new Exception('Sicherung #' . $backupID . ' ist im Format 6.5 – Vergleich mit dem Format 7 nicht möglich.');
        }
        $pagesOf = function ($view) use ($pageName) {
            $out = [];
            foreach ($view->pages as $p) {
                if ($pageName === null || ($p->pageName ?? '') === $pageName) {
                    $out[$p->pageName ?? ''] = $p;
                }
            }
            return $out;
        };
        $po = $pagesOf($old);
        $pn = $pagesOf($new);
        $short = function ($c) {
            $pr = $c->properties ?? new stdClass();
            $t = trim(str_replace("\n", ' ', (string) ($pr->text ?? $pr->textOn ?? '')));
            $n = function ($v) {
                return is_numeric($v) ? round((float) $v) : $v;
            };
            return ($c->type ?? '?') . (!empty($c->objectId) ? ' #' . $c->objectId : '') . ($t !== '' ? ' „' . mb_substr($t, 0, 30) . '“' : '')
                . ' @' . $n($c->positionX ?? 0) . ',' . $n($c->positionY ?? 0) . ' ' . $n($c->sizeWidth ?? 0) . '×' . $n($c->sizeHeight ?? 0);
        };
        $skip = ['index', 'controlName', 'selected'];
        $out = ['backup' => $backupID, 'backupTime' => date('c', $this->BackupTime($backupID)), 'pagesAdded' => [], 'pagesRemoved' => [], 'pages' => []];
        foreach ($pn as $name => $p) {
            if (!isset($po[$name])) {
                $out['pagesAdded'][] = $name;
            }
        }
        foreach ($po as $name => $p) {
            if (!isset($pn[$name])) {
                $out['pagesRemoved'][] = $name;
                continue;
            }
            $a = [];
            $b = [];
            foreach ($p->controls ?? [] as $c) {
                $a[$c->controlId ?? spl_object_id($c)] = $c;
            }
            foreach ($pn[$name]->controls ?? [] as $c) {
                $b[$c->controlId ?? spl_object_id($c)] = $c;
            }
            $d = ['added' => [], 'removed' => [], 'changed' => []];
            foreach ($b as $cid => $c) {
                if (!isset($a[$cid])) {
                    $d['added'][] = $cid . ' ' . $short($c);
                    continue;
                }
                $ch = [];
                $flat = function ($ctrl) {
                    $f = (array) $ctrl;
                    unset($f['properties']);
                    foreach ((array) ($ctrl->properties ?? []) as $k => $v) {
                        $f['properties.' . $k] = $v;
                    }
                    return $f;
                };
                $fa = $flat($a[$cid]);
                $fb = $flat($c);
                foreach (array_unique(array_merge(array_keys($fa), array_keys($fb))) as $k) {
                    if (in_array($k, $skip, true)) {
                        continue;
                    }
                    $x = json_encode($this->SortedValue($fa[$k] ?? null), JSON_UNESCAPED_UNICODE);
                    $y = json_encode($this->SortedValue($fb[$k] ?? null), JSON_UNESCAPED_UNICODE);
                    if ($x !== $y) {
                        $ch[] = $k . ': ' . mb_substr($x, 0, 60) . ' → ' . mb_substr($y, 0, 60);
                    }
                }
                if ($ch) {
                    $d['changed'][] = $cid . ' ' . $short($c) . ' | ' . implode('; ', $ch);
                }
            }
            foreach ($a as $cid => $c) {
                if (!isset($b[$cid])) {
                    $d['removed'][] = $cid . ' ' . $short($c);
                }
            }
            $pageChanged = [];
            foreach (array_unique(array_merge(array_keys((array) $p), array_keys((array) $pn[$name]))) as $k) {
                if ($k !== 'controls' && json_encode($this->SortedValue($p->$k ?? null)) !== json_encode($this->SortedValue($pn[$name]->$k ?? null))) {
                    $pageChanged[] = $k;
                }
            }
            if ($d['added'] || $d['removed'] || $d['changed'] || $pageChanged) {
                if ($pageChanged) {
                    $d['pageProperties'] = $pageChanged;
                }
                $out['pages'][$name] = $d;
            }
        }
        return $out;
    }

    private function RestorePage7(int $viewID, int $backupID, string $pageName, bool $dryRun, string $note): array
    {
        $old = $this->LoadBackup($viewID, $backupID);
        if (!isset($old->schemaVersion)) {
            throw new Exception('Sicherung #' . $backupID . ' ist im Format 6.5 – Seite lässt sich nicht ins Format 7 übernehmen.');
        }
        if (!$dryRun && $this->ApiInstance() === 0) {
            $this->ApiCall('IPSV_ReplaceView');
        }
        $original = IPS_GetMediaContent($viewID);
        [$view, $revision] = $this->LoadView7($viewID);
        $external = $this->ExternalChange($viewID, $view);
        $page = json_decode(json_encode($this->FindPage7($old, $pageName)));
        // controlIds, die inzwischen auf einer anderen Seite stehen, neu vergeben
        $used = [];
        foreach ($view->pages as $p) {
            if (($p->pageName ?? '') === $pageName) {
                continue;
            }
            foreach ($p->controls ?? [] as $c) {
                $used[(int) ($c->controlId ?? 0)] = true;
            }
        }
        $next = $this->NextControlId7($view);
        foreach ($page->controls ?? [] as $c) {
            $next = max($next, (int) ($c->controlId ?? 0) + 1);
        }
        $renumbered = 0;
        foreach ($page->controls ?? [] as $c) {
            if (isset($used[(int) ($c->controlId ?? 0)])) {
                $c->controlId = $next++;
                $c->controlName = preg_replace('/^IPS/', '', $c->type ?? 'Control') . $c->controlId;
                $renumbered++;
            }
        }
        // Bilder der Seite mitnehmen, die in der aktuellen Ansicht fehlen
        $have = [];
        foreach ($view->images as $img) {
            $have[(int) ($img->imageHash ?? 0)] = true;
        }
        $needed = [(int) ($page->backgroundImage ?? 0) => true, (int) ($page->pageImage ?? 0) => true];
        foreach ($page->controls ?? [] as $c) {
            foreach (self::$V7_IMAGE_KEYS as $k) {
                $needed[(int) ($c->properties->$k ?? 0)] = true;
            }
            foreach ($c->associations ?? [] as $a) {
                $needed[(int) ($a->image ?? 0)] = true;
            }
        }
        $images = 0;
        foreach ($old->images ?? [] as $img) {
            $h = (int) ($img->imageHash ?? 0);
            if (isset($needed[$h]) && !isset($have[$h])) {
                $view->images[] = $img;
                $have[$h] = true;
                $images++;
            }
        }
        $replaced = false;
        foreach ($view->pages as $i => $p) {
            if (($p->pageName ?? '') === $pageName) {
                $view->pages[$i] = $page;
                $replaced = true;
            }
        }
        if (!$replaced) {
            $view->pages[] = $page;
        }
        $this->UpdateUsedIDs7($view);
        $view->properties->nextControlId = $this->NextControlId7($view);
        $problems = $this->Validate7($view);
        if ($problems) {
            throw new Exception('Prüfung fehlgeschlagen, nichts gespeichert: ' . implode(' | ', array_slice($problems, 0, 25)));
        }
        $result = ['format' => '7', 'page' => $pageName, 'from' => $backupID, 'replaced' => $replaced, 'renumbered' => $renumbered,
            'imagesAdded' => $images, 'saved' => false];
        $hints = $this->Hints7($view, [$pageName]);
        if ($hints) {
            $result['hints'] = $hints;
        }
        if ($external !== null) {
            $result['externalChange'] = $external;
        }
        if ($dryRun) {
            return $result;
        }
        return array_merge($result, $this->BackupAndSave7($viewID, $original, $view, $revision,
            $note !== '' ? $note : 'Seite „' . $pageName . '“ aus #' . $backupID));
    }

    // Neue Ansicht im Format 7 aus einer Vorlage (nur Hauptseite ohne Elemente), angelegt über IPSV_CreateView
    private function CreateView7(string $name, int $templateID): array
    {
        [$tpl] = $this->LoadView7($templateID);
        $main = null;
        foreach ($tpl->pages as $p) {
            if (($p->pageType ?? '') === 'main') {
                $main = json_decode(json_encode($p));
                break;
            }
        }
        if ($main === null) {
            throw new Exception('Die Vorlage hat keine Hauptseite.');
        }
        $main->controls = [];
        $main->backgroundImage = 0;
        $main->pageImage = 0;
        $main->pageTitle = $name;
        $tpl->pages = [$main];
        $tpl->images = [];
        if (isset($tpl->virtualObjects)) {
            $tpl->virtualObjects = [];
        }
        if (isset($tpl->UsedIDs)) {
            $tpl->UsedIDs = new stdClass();
        }
        unset($tpl->editor);
        $tpl->properties->name = $name;
        $tpl->properties->nextControlId = 1;
        $data = $this->ApiCall('IPSV_CreateView', IPS_GetParent($templateID), $name, $this->EncodeView7($tpl));
        $id = (int) ($data['viewID'] ?? 0);
        $rev = (string) ($data['revision'] ?? '');
        // Gespeicherte View-Kennung an das neue Medium anpassen
        if ($id > 0) {
            [$created, $rev] = $this->LoadView7($id);
            if ((int) ($created->properties->id ?? 0) !== $id) {
                $created->properties->id = $id;
                $r = $this->ApiCall('IPSV_UpdateViewProperties', $id, $this->EncodeView7($created->properties), $rev);
                $rev = (string) ($r['revision'] ?? $rev);
            }
            $this->RememberState($id);
        }
        $this->SetValue('AllowCreateView', false); // Freigabe gilt nur für eine neue Ansicht
        return ['view' => $id, 'format' => '7', 'mainPage' => $main->pageName, 'revision' => $rev, 'savedVia' => 'IPSViewAPI',
            'cacheReset' => $this->ResetClientCache()];
    }
}
