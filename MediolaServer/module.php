<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/common.php';
require_once __DIR__ . '/../libs/local.php';

class MediolaServer extends IPSModuleStrict
{
    use MediolaServer\StubsCommonLib;
    use MediolaServerLocalLib;

    private static $semaphoreTM = 250;

    // maximale Länge von Fehlertext und Wert in der Antwort des Mediola-Tasks
    private static $maxReplyLength = 1000;

    private $SemaphoreID;

    public function __construct(int $InstanceID)
    {
        parent::__construct($InstanceID);

        $this->CommonConstruct(__DIR__);
        $this->SemaphoreID = __CLASS__ . '_' . $InstanceID;
    }

    public function __destruct()
    {
        $this->CommonDestruct();
    }

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyBoolean('module_disable', false);

        $this->RegisterPropertyString('hostname', '');
        $this->RegisterPropertyInteger('port', 80);

        $this->RegisterPropertyString('accesstoken', '');
        $this->RegisterPropertyString('password', '');

        $this->RegisterPropertyString('task_ident', 'ips-callback=1');

        // maximales Alter eines Queue-Eintrags
        $this->RegisterPropertyInteger('max_age', 60 * 60);
        // maximales Wartezeit eines Queue-Eintrags nach Task-Aufruf
        $this->RegisterPropertyInteger('max_wait', 10);

        $this->RegisterPropertyInteger('update_interval', 5);

        $this->RegisterPropertyString('hook', '/hook/MediolaServer');

        $this->RegisterPresentationProperty();

        $this->RegisterAttributeString('UpdateInfo', json_encode([]));
        $this->RegisterAttributeString('ModuleStats', json_encode([]));

        $this->RegisterTimer('UpdateStatus', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "UpdateStatus", "");');
        $this->RegisterTimer('Cycle', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "Cycle", "");');

        $this->RegisterMessage(0, IPS_KERNELMESSAGE);
    }

    public function Destroy(): void
    {
        if (IPS_InstanceExists($this->InstanceID) == false) {
            $this->CommonCleanupHook();
        }
        parent::Destroy();
    }

    private function CheckModuleConfiguration(): array
    {
        $r = [];

        $hostname = $this->ReadPropertyString('hostname');
        if ($hostname == '') {
            $this->SendDebug(__FUNCTION__, '"hostname" is empty', 0);
            $r[] = $this->Translate('Hostname is missing');
        }

        $port = $this->ReadPropertyInteger('port');
        if ($port == 0) {
            $this->SendDebug(__FUNCTION__, '"port" is empty', 0);
            $r[] = $this->Translate('Port is missing');
        }

        $hook = $this->ReadPropertyString('hook');
        if ($hook != '' && $this->HookIsUsed($hook)) {
            $this->SendDebug(__FUNCTION__, '"hook" is already used', 0);
            $r[] = $this->Translate('Webhook is already used');
        }

        return $r;
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        // Variablenprofile nur ohne Darstellungen anlegen; vorhandene bleiben erhalten
        if ($this->UsePresentation() == false) {
            $this->InstallVarProfiles(false);
        }

        $this->MaintainReferences();

        if ($this->CheckPrerequisites() != false) {
            $this->MaintainTimer('UpdateStatus', 0);
            $this->MaintainTimer('Cycle', 0);
            $this->MaintainStatus(self::$IS_INVALIDPREREQUISITES);
            $this->MaintainHook(false);
            return;
        }

        if ($this->CheckUpdate() != false) {
            $this->MaintainTimer('UpdateStatus', 0);
            $this->MaintainTimer('Cycle', 0);
            $this->MaintainStatus(self::$IS_UPDATEUNCOMPLETED);
            $this->MaintainHook(false);
            return;
        }

        if ($this->CheckConfiguration() != false) {
            $this->MaintainTimer('UpdateStatus', 0);
            $this->MaintainTimer('Cycle', 0);
            $this->MaintainStatus(self::$IS_INVALIDCONFIG);
            $this->MaintainHook(false);
            return;
        }

        $vpos = 0;
        $this->CommonMaintainVariable('Queue', $this->Translate('Callback-Queue'), VARIABLETYPE_STRING, '', $vpos++, true);
        $this->CommonMaintainVariable('UnfinishedActions', $this->Translate('Count of unfinished actions'), VARIABLETYPE_INTEGER, '', $vpos++, true);
        $this->CommonMaintainVariable('Hardware', $this->Translate('Hardware'), VARIABLETYPE_STRING, '', $vpos++, true);
        $this->CommonMaintainVariable('Firmware', $this->Translate('Firmware version'), VARIABLETYPE_STRING, '', $vpos++, true);
        $this->CommonMaintainVariable('BootTime', $this->Translate('Boot time'), VARIABLETYPE_INTEGER, '~UnixTimestamp', $vpos++, true);
        $this->CommonMaintainVariable('Status', $this->Translate('State'), VARIABLETYPE_BOOLEAN, '~Alert.Reversed', $vpos++, true);

        $module_disable = $this->ReadPropertyBoolean('module_disable');
        if ($module_disable) {
            $this->MaintainTimer('UpdateStatus', 0);
            $this->MaintainTimer('Cycle', 0);
            $this->MaintainStatus(IS_INACTIVE);
            $this->MaintainHook(false);
            return;
        }

        $this->MaintainStatus(IS_ACTIVE);

        $this->MaintainHook(true);

        if (IPS_GetKernelRunlevel() == KR_READY) {
            $this->SetUpdateInterval();
            $this->SetTimer();
        }
    }

    public function Migrate(string $JSONData): string
    {
        parent::Migrate($JSONData);

        $data = $this->MigrateDecode($JSONData);
        if ($data == false) {
            return '';
        }
        $changed = $this->MigratePresentationProperty($data);
        return $changed ? $this->MigrateEncode($data) : '';
    }

    public function MessageSink(int $tstamp, int $senderID, int $message, array $data): void
    {
        parent::MessageSink($tstamp, $senderID, $message, $data);

        if ($message == IPS_KERNELMESSAGE && $data[0] == KR_READY) {
            $this->MaintainHook($this->GetBuffer('HookActive') == 'true');
            $module_disable = $this->ReadPropertyBoolean('module_disable');
            if ($module_disable == false) {
                $this->SetUpdateInterval();
                $this->SetTimer();
            }
        }
    }

    private function SetUpdateInterval(): void
    {
        $min = $this->ReadPropertyInteger('update_interval');
        $msec = $min > 0 ? $min * 1000 * 60 : 0;
        $this->MaintainTimer('UpdateStatus', $msec);
    }

    private function Cycle(): void
    {
        $this->CheckAction();
        $this->SetTimer();
    }

    private function SetTimer(): void
    {
        $n = $this->GetValue('UnfinishedActions');
        if ($n) {
            $msec = 250;
        } else {
            $sdata = $this->GetValue('Queue');
            if ($sdata != '') {
                $ts = time();
                $max_age = $this->ReadPropertyInteger('max_age');
                $actions = $this->GetQueue();
                foreach ($actions as $action) {
                    if ($action['creation'] < time() - $max_age) {
                        continue;
                    }
                    if ($action['creation'] < $ts) {
                        $ts = $action['creation'];
                    }
                }
                $sec = $ts - time() + $max_age;
                if ($sec < 1) {
                    $sec = 1;
                }
                $msec = $sec * 1000;
            } else {
                $msec = 0;
            }
        }
        $this->SendDebug(__FUNCTION__, 'unfinished actions=' . $n . ', msec=' . $msec, 0);
        $this->MaintainTimer('Cycle', $msec);
    }

    // WebHook registrieren bzw. abmelden; vor KR_READY nur vormerken, MessageSink() holt es dann nach.
    //   Ein zuvor registrierter, inzwischen geänderter Hook wird dabei abgemeldet (CommonMaintainHook())
    private function MaintainHook(bool $active): void
    {
        $this->SetBuffer('HookActive', $active ? 'true' : 'false');
        if (IPS_GetKernelRunlevel() == KR_READY) {
            $this->CommonMaintainHook($active ? $this->ReadPropertyString('hook') : '');
        }
    }

    private function GetFormElements()
    {
        $formElements = $this->GetCommonFormElements('Mediola Server Gateway');

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            return $formElements;
        }

        $hook = $this->ReadPropertyString('hook');
        if ($this->ReadPropertyBoolean('module_disable') == false && $hook != '') {
            $hint = $this->HookOwnerHint($hook);
            if ($hint != '') {
                $formElements[] = [
                    'type'    => 'Label',
                    'bold'    => true,
                    'caption' => $hint,
                ];
            }
        }

        if ($this->ReadPropertyString('hook') != '' && $this->HookSenderIsRestricted() == false) {
            $formElements[] = [
                'type'    => 'Label',
                'bold'    => true,
                'caption' => 'Attention: the webhook only accepts calls from the address of the MediolaServer; this does not protect it, because the hostname is missing, cannot be resolved or is a local address (e.g. accessible via the Connect address)!'
            ];
        }

        $formElements[] = [
            'type'    => 'CheckBox',
            'name'    => 'module_disable',
            'caption' => 'Disable instance'
        ];

        $formElements[] = [
            'type'    => 'ValidationTextBox',
            'name'    => 'hostname',
            'caption' => 'Hostname',
        ];
        $formElements[] = [
            'type'    => 'Label',
            'caption' => 'Port is 80 for the Gateway and typically 8088 for the NEO Server'
        ];
        $formElements[] = [
            'type'    => 'NumberSpinner',
            'name'    => 'port',
            'caption' => 'Port',
        ];

        $formElements[] = $this->GetSecretFormItem('accesstoken', 'Accesstoken');
        $formElements[] = $this->GetSecretFormItem('password', 'Password');

        $formElements[] = [
            'type'    => 'ValidationTextBox',
            'name'    => 'task_ident',
            'caption' => 'Ident of mediola-task',
        ];
        $formElements[] = [
            'type'    => 'NumberSpinner',
            'name'    => 'max_age',
            'suffix'  => 'Seconds',
            'caption' => 'Maximum age of queue-entries',
        ];
        $formElements[] = [
            'type'    => 'NumberSpinner',
            'minimum' => 0,
            'suffix'  => 'Seconds',
            'name'    => 'max_wait',
            'caption' => 'Maximum wait for reply',
        ];

        $formElements[] = [
            'type'    => 'NumberSpinner',
            'minimum' => 0,
            'suffix'  => 'Minutes',
            'name'    => 'update_interval',
            'caption' => 'Update status interval',
        ];

        $formElements[] = $this->GetPresentationFormItem();

        $formElements = array_merge($formElements, $this->GetLoggingDebugFormElements(true));

        return $formElements;
    }

    private function GetFormActions()
    {
        $formActions = [];

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            $formActions[] = $this->GetCompleteUpdateFormAction();

            $formActions[] = $this->GetInformationFormItem();
            $formActions[] = $this->GetReferencesFormAction();

            return $formActions;
        }

        $formActions[] = [
            'type'    => 'Button',
            'caption' => 'Verify Configuration',
            'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "VerifyConfiguration", "");',
        ];
        $formActions[] = [
            'type'    => 'Button',
            'caption' => 'Update status',
            'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "UpdateStatus", "");',
        ];
        $formActions[] = [
            'type'    => 'Button',
            'caption' => 'Show Queue',
            'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "ShowQueue", "");',
        ];

        /*
            /getLogs
            /cmd?XC_FNC=GetSI&at=null

         */

        $formActions[] = $this->GetReferencesFormAction();

        return $formActions;
    }

    private function LocalRequestAction($ident, $value)
    {
        $r = true;
        switch ($ident) {
            case 'VerifyConfiguration':
                $this->VerifyConfiguration();
                break;
            case 'UpdateStatus':
                $this->UpdateStatus();
                break;
            case 'ShowQueue':
                $this->ShowQueue();
                break;
            case 'Cycle':
                $this->Cycle();
                break;
            default:
                $r = false;
                break;
        }
        return $r;
    }

    public function RequestAction(string $ident, mixed $value): void
    {
        if ($this->LocalRequestAction($ident, $value)) {
            return;
        }
        if ($this->CommonRequestAction($ident, $value)) {
            return;
        }

        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return;
        }

        switch ($ident) {
            default:
                $this->SendDebug(__FUNCTION__, 'invalid ident ' . $ident, 0);
                break;
        }
    }

    private function UpdateStatus(): void
    {
        if ($this->GetStatus() == IS_INACTIVE) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return;
        }

        $status = false;
        $ret = $this->do_HttpRequest('/info', []);
        if (is_array($ret) && isset($ret['XC_SUC'])) {
            $data = $ret['XC_SUC'];

            $hwv = $data['hwv']; // Hardware-Version
            $mhv = $data['mhv']; // Hardware-Version
            $hw = $hwv . ' - ' . $mhv;
            switch ($hwv) {
                case 'A1':
                    $hw .= ' (NEO Server)';
                    break;
                case 'E1':
                    $hw .= ' (Gateway V5)';
                    break;
                case 'EA':
                    $hw .= ' (Gateway V5+)';
                    break;
                default:
                    break;
            }
            $this->SetValue('Hardware', $hw);

            $msv = $data['msv']; // Firmware
            $this->SetValue('Firmware', $msv);

            $start = $data['start']; // Startzeitpunkt
            $this->SetValue('BootTime', $start);

            $status = true;
        }

        $this->SetValue('Status', $status);
    }

    private function VerifyConfiguration(): void
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            $this->PopupMessage($this->GetStatusText());
            return;
        }

        $msg = '';
        $err = '';
        $ret = $this->do_HttpRequest('/info', []);
        if (is_array($ret)) {
            if (isset($ret['XC_SUC'])) {
                $data = $ret['XC_SUC'];
                $name = $data['name'];
                $msv = $data['msv']; // Firmware
                $hwv = $data['hwv']; // Hardware-Version
                $start = $data['start']; // Startzeitpunkt
                switch ($hwv) {
                    case 'A1':
                        $hw = 'NEO Server';
                        break;
                    case 'E1':
                        $hw = 'Gateway V5';
                        break;
                    case 'EA':
                        $hw = 'Gateway V5+';
                        break;
                    default:
                        $hw = $this->Translate('unknown type') . ' \'' . $hwv . '\'';
                        break;
                }

                $msg = PHP_EOL;
                $msg .= $this->Translate('check succeeded') . ':' . PHP_EOL;
                $msg .= '  ' . $this->Translate('Name') . ': ' . $name . PHP_EOL;
                $msg .= '  ' . $this->Translate('Hardware') . ': ' . $hw . PHP_EOL;
                $msg .= '  ' . $this->Translate('Firmware') . ': ' . $msv . PHP_EOL;
                $msg .= '  ' . $this->Translate('Boot time') . ': ' . date('d.m.Y H:i', $start);
            } elseif (isset($ret['XC_ERR'])) {
                $err = $this->Translate('error') . ': ' . ($ret['XC_ERR']['msg'] ?? '');
            } else {
                $err = $this->Translate('unknown result') . ': ' . print_r($ret, true);
            }
        } else {
            $msg = PHP_EOL;
            $msg .= $this->Translate('check failed') . ':' . PHP_EOL;
            $err = $this->Translate('reason unknown');
        }
        if ($err != '') {
            $msg = PHP_EOL;
            $msg .= $this->Translate('check failed') . ':' . PHP_EOL;
            $msg .= '  ' . $err;
        }
        $this->PopupMessage($msg);
    }

    private function ShowQueue(): void
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            $this->PopupMessage($this->GetStatusText());
            return;
        }

        $msg = $this->Translate('Information of callback-queue') . PHP_EOL;
        $msg .= PHP_EOL;

        $sdata = $this->GetValue('Queue');
        if ($sdata != '') {
            $n_pending = 0;
            $n_wait = 0;
            $n_overdue = 0;
            $n_done = 0;
            $n_ok = 0;
            $n_fail = 0;
            $n_other = 0;

            $msg .= $this->Translate('List of actions') . ':' . PHP_EOL;
            $actions = $this->GetQueue();
            foreach ($actions as $action) {
                $id = $action['id'];
                switch ($action['status']) {
                    case 'pending':
                        $n_pending++;
                        break;
                    case 'waiting':
                        $n_wait++;
                        break;
                    case 'overdue':
                        $n_overdue++;
                        break;
                    case 'done':
                        $n_done++;
                        break;
                    case 'ok':
                        $n_ok++;
                        break;
                    case 'fail':
                        $n_fail++;
                        break;
                    default:
                        $n_other++;
                        break;
                }
                $status = $action['status'];
                $data = $action['data'];
                $mode = $data['mode'] ?? '';
                switch ($mode) {
                    case 'executeCommand':
                        $md = 'cmd';
                        $keys = ['room', 'device', 'action', 'value'];
                        break;
                    case 'executeMacro':
                        $md = 'macro';
                        $keys = ['group', 'macro'];
                        break;
                    case 'getStatus':
                        $md = 'status';
                        $keys = ['room', 'device', 'action', 'variable'];
                        break;
                    default:
                        $md = $mode;
                        $keys = [];
                        break;
                }

                $r = '';
                foreach ($keys as $key) {
                    if (isset($data[$key])) {
                        $r .= ($r != '' ? ', ' : '') . $this->Translate($key) . '=' . $data[$key];
                    }
                }
                $s = $this->Translate('id') . '=' . $id;
                $s .= ', ' . $this->Translate('status') . '=' . $status;
                $s .= ', ' . $this->Translate('created') . '=' . date('H:i', $action['creation']);
                $s .= ', ' . $md . ' [' . $r . ']';
                if (isset($action['duration'])) {
                    $s .= ', ' . $this->Translate('duration') . '=' . sprintf('%.2f', $action['duration']);
                }
                if (isset($action['err'])) {
                    $s .= ', ' . $this->Translate('error') . '=' . $action['err'];
                }
                $msg .= '  ' . $s . PHP_EOL;
            }

            $s = '';
            if ($n_pending) {
                $s .= '  ' . $this->Translate('pending') . ': ' . $n_pending . PHP_EOL;
            }
            if ($n_wait) {
                $s .= '  ' . $this->Translate('waiting') . ': ' . $n_wait . PHP_EOL;
            }
            if ($n_overdue) {
                $s .= '  ' . $this->Translate('overdue') . ': ' . $n_overdue . PHP_EOL;
            }
            if ($n_done) {
                $s .= '  ' . $this->Translate('done') . ': ' . $n_done . PHP_EOL;
            }
            if ($n_ok) {
                $s .= '  ' . $this->Translate('ok') . ': ' . $n_ok . PHP_EOL;
            }
            if ($n_fail) {
                $s .= '  ' . $this->Translate('fail') . ': ' . $n_fail . PHP_EOL;
            }
            if ($n_other) {
                $s .= '  ' . $this->Translate('other') . ': ' . $n_other . PHP_EOL;
            }

            $msg .= PHP_EOL;
            $msg .= $this->Translate('Count of actions') . ':' . PHP_EOL;
            $msg .= $s . PHP_EOL;
        } else {
            $msg .= '  ' . $this->Translate('no entries');
        }

        $this->PopupMessage($msg);
    }

    protected function ProcessHookData(): void
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $this->SendDebug(__FUNCTION__, 'uri=' . $uri . ', remote=' . $remote, 0);

        $pos = strpos($uri, '?');
        $baseuri = $pos !== false ? substr($uri, 0, $pos) : $uri;
        if ($baseuri != $this->ReadPropertyString('hook')) {
            http_response_code(404);
            die('File not found!');
        }

        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => reject', 0);
            http_response_code(503);
            die('Service unavailable');
        }

        $addrs = $this->GetHookSenderAddresses();
        if (in_array($this->NormalizeAddress($remote), $addrs, true) == false) {
            $s = 'webhook call from ' . $remote . ' rejected (allowed: ' . implode(', ', $addrs) . ')';
            $this->SendDebug(__FUNCTION__, $s, 0);
            // höchstens einmal pro Stunde ins Log, um es bei wiederholten Aufrufen nicht zu fluten
            $last = (int) $this->GetBuffer('HookRejectLogged');
            if ($last < time() - 3600) {
                $this->SetBuffer('HookRejectLogged', (string) time());
                $this->LogMessage($s, KL_WARNING);
            }
            http_response_code(403);
            die('Forbidden');
        }

        $this->Callback($_GET);
    }

    private function NormalizeAddress(string $addr)
    {
        $addr = strtolower(trim($addr));
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/', $addr, $r) === 1) {
            $addr = $r[1];
        }
        return $addr;
    }

    // Adressen, von denen der WebHook aufgerufen werden darf (die des MediolaServer)
    private function GetHookSenderAddresses(): array
    {
        $hostname = trim($this->ReadPropertyString('hostname'));
        if ($hostname == '') {
            return [];
        }
        if (filter_var($hostname, FILTER_VALIDATE_IP) !== false) {
            return [$this->NormalizeAddress($hostname)];
        }
        $ips = @gethostbynamel($hostname);
        if (is_array($ips) == false) {
            $this->SendDebug(__FUNCTION__, 'unable to resolve "' . $hostname . '"', 0);
            return [];
        }
        return array_map([$this, 'NormalizeAddress'], $ips);
    }

    // schränkt die Adressprüfung den Zugriff wirksam ein (keine lokale Adresse, über die auch Connect hereinkommt)?
    private function HookSenderIsRestricted(): bool
    {
        $addrs = $this->GetHookSenderAddresses();
        if ($addrs == []) {
            return false;
        }
        foreach ($addrs as $addr) {
            if ($addr == '::1' || substr($addr, 0, 4) == '127.') {
                return false;
            }
        }
        return true;
    }

    private function GetQueue()
    {
        $sdata = $this->GetValue('Queue');
        $actions = @json_decode((string) $sdata, true);
        return is_array($actions) ? $actions : [];
    }

    private function do_HttpRequest($cmd, $args)
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return;
        }

        $hostname = $this->ReadPropertyString('hostname');
        $port = $this->ReadPropertyInteger('port');
        $accesstoken = $this->ReadPropertyString('accesstoken');
        $password = $this->ReadPropertyString('password');

        $url = 'http://' . $hostname;
        if ($port > 0) {
            $url .= ':' . $port;
        }
        $url .= (substr($cmd, 0, 1) != '/' ? '/' : '') . $cmd;
        $query = [];
        if ($accesstoken != '') {
            $query[] = 'at=' . rawurlencode($accesstoken);
        } elseif ($password != '') {
            $query[] = 'auth=' . rawurlencode($password);
        }
        // Variante für das Log, dort ohne Freigabe-Möglichkeit immer maskiert
        $query_masked = $query != [] ? [preg_replace('/=.*$/', '=***', $query[0])] : [];
        foreach ((array) $args as $arg => $value) {
            $s = $arg;
            if ($value != '') {
                $s .= '=' . rawurlencode((string) $value);
            }
            $query[] = $s;
            $query_masked[] = $s;
        }
        $url_masked = $url . ($query_masked != [] ? '?' . implode('&', $query_masked) : '');
        $url .= $query != [] ? '?' . implode('&', $query) : '';
        $secrets = [$accesstoken, $password];

        $this->SendDebug(__FUNCTION__, 'http-get: url=' . $this->MaskSecrets($url, $secrets), 0);

        $time_start = microtime(true);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($ch, CURLOPT_HEADER, 0);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        $cdata = curl_exec($ch);
        $cerrno = curl_errno($ch);
        $cerror = $cerrno ? curl_error($ch) : '';
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        $duration = round(microtime(true) - $time_start, 2);
        $this->SendDebug(__FUNCTION__, ' => errno=' . $cerrno . ', httpcode=' . $httpcode . ', duration=' . $duration . 's', 0);

        $statuscode = 0;
        $err = '';
        $jdata = '';
        $ret = false;
        if ($cerrno) {
            $err = 'got curl-errno ' . $cerrno . ' (' . $cerror . ')';
        } elseif ($httpcode != 200) {
            $err = 'got http-code ' . $httpcode;
        } else {
            $jdata = @json_decode((string) $cdata, true);
            if (is_array($jdata) == false) {
                $err = 'malformed response';
                $this->SendDebug(__FUNCTION__, 'cdata=' . $this->MaskSecrets($cdata, $secrets), 0);
            } else {
                $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskSecrets($jdata, $secrets), 0);
                if (isset($jdata['XC_SUC'])) {
                    $ret = $jdata;
                } else {
                    if (isset($jdata['XC_ERR'])) {
                        $ret = $jdata;
                        $err = $ret['XC_ERR']['msg'] ?? 'unknown error';
                    } else {
                        $ret = false;
                        $err = 'unknown result ' . $cdata;
                    }
                }
            }
        }

        if ($err != '') {
            $this->MaintainStatus(self::$IS_SERVERERROR);
            $this->LogMessage('url=' . $url_masked . ' => err=' . $err, KL_WARNING);
            $this->SendDebug(__FUNCTION__, ' => err=' . $err, 0);
        } else {
            $this->MaintainStatus(IS_ACTIVE);
        }

        return $ret;
    }

    public function CallTask(string $args)
    {
        $hostname = $this->ReadPropertyString('hostname');

        $jargs = @json_decode($args, true);
        if (is_array($jargs) == false) {
            $n = strpos($args, '=');
            if ($n) {
                $arg = substr($args, 0, $n);
                $value = substr($args, ($n + 1));
            } else {
                $arg = $args;
                $value = '';
            }
            $jargs = [$arg => $value];
        }
        $ret = $this->do_HttpRequest('/tm/http', $jargs);
        $r = is_array($ret) && isset($ret['XC_SUC']);
        $ident = '';
        foreach ($jargs as $arg => $value) {
            $ident .= ($ident != '' ? '&' : '') . $arg . '=' . $value;
        }
        $s = 'call task \'' . $ident . '\' on ' . $hostname . ' => ' . ($r ? 'succeed' : 'failed');
        $this->SendDebug(__FUNCTION__, $s, 0);
        $this->LogMessage($s, KL_MESSAGE);
        return $r;
    }

    private function setVal(string $adr, string $type, string $value)
    {
        $args = [
            'XC_FNC' => 'setVar',
            'id'     => $adr,
            'type'   => $type,
            'value'  => $value,
        ];
        $ret = $this->do_HttpRequest('/cmd', $args);
        $r = is_array($ret) && isset($ret['XC_SUC']);
        return $r;
    }

    private function encode_num(int $val): false|string
    {
        if ($val < 0) {
            if ($val < -2147483648) {
                return false;
            }
            $val = 4294967296 - ($val * -1);
        } else {
            if ($val > 2147483647) {
                return false;
            }
        }
        $str = strtoupper(dechex($val));
        while (strlen($str) < 4) {
            $str = '0' . $str;
        }
        return $str;
    }

    private function decode_num(string $str): false|int|float
    {
        if ($str == '') {
            return false;
        }
        $val = hexdec($str);
        if ($val > 2147483647) {
            $val = (4294967296 - $val) * -1;
        }
        return $val;
    }

    public function SetValueString(string $adr, string $sval)
    {
        $hostname = $this->ReadPropertyString('hostname');

        $value = rawurlencode($sval);
        $r = $this->setVal($adr, 'STRING', $value);
        $s = 'set var adr=' . $adr . ', sval=\'' . $sval . '\', value=\'' . $value . '\', host=' . $hostname . ' => ' . ($r ? 'succeed' : 'failed');
        $this->SendDebug(__FUNCTION__, $s, 0);
        $s = 'set var \'' . $adr . '\' to value \'' . $sval . '\' on ' . $hostname . ' => ' . ($r ? 'succeed' : 'failed');
        $this->LogMessage($s, KL_MESSAGE);
        return $r;
    }

    public function SetValueBoolean(string $adr, bool $bval)
    {
        $hostname = $this->ReadPropertyString('hostname');

        $value = $bval ? 'on' : 'off';
        $r = $this->setVal($adr, 'ONOFF', $value);
        $s = 'set var adr=' . $adr . ', bval=' . ($bval ? 'true' : 'false') . ', value=\'' . $value . '\', host=' . $hostname . ' => ' . ($r ? 'succeed' : 'failed');
        $this->SendDebug(__FUNCTION__, $s, 0);
        $s = 'set var \'' . $adr . '\' to value \'' . ($bval ? 'true' : 'false') . '\' on ' . $hostname . ' => ' . ($r ? 'succeed' : 'failed');
        $this->LogMessage($s, KL_MESSAGE);
        return $r;
    }

    public function SetValueInteger(string $adr, int $ival)
    {
        $hostname = $this->ReadPropertyString('hostname');

        $value = $this->encode_num($ival);
        if ($value == false) {
            $s = 'unable to set var \'' . $adr . '\' to value \'' . $ival . '\' on ' . $hostname . ' => invalid number or outside of range';
            $this->LogMessage($s, KL_MESSAGE);
            return false;
        }
        $r = $this->setVal($adr, 'INT', $value);
        $s = 'set var adr=' . $adr . ', ival=' . $ival . ', value=\'' . $value . '\', host=' . $hostname . ' => ' . ($r ? 'succeed' : 'failed');
        $this->SendDebug(__FUNCTION__, $s, 0);
        $s = 'set var \'' . $adr . '\' to value \'' . $ival . '\' on ' . $hostname . ' => ' . ($r ? 'succeed' : 'failed');
        $this->LogMessage($s, KL_MESSAGE);
        return $r;
    }

    public function SetValueFloat(string $adr, float $fval)
    {
        $hostname = $this->ReadPropertyString('hostname');

        $ival = (int) round($fval * 100);
        $value = $this->encode_num($ival);
        if ($value == false) {
            $s = 'unable to set var \'' . $adr . '\' to value \'' . $ival . '\' on ' . $hostname . ' => invalid number or outside of range';
            $this->LogMessage($s, KL_MESSAGE);
            return false;
        }
        $r = $this->setVal($adr, 'FLOAT', $value);
        $s = 'set var adr=' . $adr . ', fval=' . $fval . ', value=\'' . $value . '\', host=' . $hostname . ' => ' . ($r ? 'succeed' : 'failed');
        $this->SendDebug(__FUNCTION__, $s, 0);
        $s = 'set var \'' . $adr . '\' to value \'' . $fval . '\' on ' . $hostname . ' => ' . ($r ? 'succeed' : 'failed');
        $this->LogMessage($s, KL_MESSAGE);
        return $r;
    }

    private function getVal(string $adr, string $type)
    {
        $args = [
            'XC_FNC' => 'GetStates',
        ];
        $ret = $this->do_HttpRequest('/cmd', $args);
        $r = false;
        if (is_array($ret) && isset($ret['XC_SUC'])) {
            $devices = $ret['XC_SUC'];
            $this->SendDebug(__FUNCTION__, 'devices=' . print_r($devices, true), 0);
            foreach ($devices as $device) {
                $this->SendDebug(__FUNCTION__, 'device=' . print_r($device, true), 0);
                if (isset($device['adr']) == false || isset($device['type']) == false) {
                    continue;
                }
                if ($device['adr'] == $adr && $device['type'] == $type) {
                    $r = $device['state'];
                    break;
                }
            }
        }
        return $r;
    }

    public function GetValueString(string $adr): string|false
    {
        $hostname = $this->ReadPropertyString('hostname');

        $value = $this->getVal($adr, 'STRING');
        if ($value == false) {
            $sval = false;
            $e = 'error';
        } else {
            $sval = rawurldecode($value);
            $e = 'ok';
        }
        $s = 'get var adr=' . $adr . ', value=\'' . $value . '\', sval=\'' . $sval . '\', host=' . $hostname . ' => ' . $e;
        $this->SendDebug(__FUNCTION__, $s, 0);
        return $sval;
    }

    public function GetValueBoolean(string $adr)
    {
        $hostname = $this->ReadPropertyString('hostname');

        $value = $this->getVal($adr, 'ONOFF');
        if ($value == false) {
            $bval = false;
            $e = 'error';
        } else {
            if ($value != 'ON' && $value != 'OFF') {
                $bval = false;
                $e = 'invalid';
            } else {
                $bval = $value == 'ON' ? true : false;
                $e = 'ok';
            }
        }
        $s = 'get var adr=' . $adr . ', value=\'' . $value . '\', bval=\'' . ($bval ? 'true' : 'false') . '\', host=' . $hostname . ' => ' . $e;
        $this->SendDebug(__FUNCTION__, $s, 0);
        return $bval;
    }

    public function GetValueInteger(string $adr)
    {
        $hostname = $this->ReadPropertyString('hostname');

        $value = $this->getVal($adr, 'INT');
        if ($value == false) {
            $ival = false;
            $e = 'error';
        } else {
            $ival = $this->decode_num($value);
            if ($ival == false) {
                $e = 'invalid';
            } else {
                $e = 'ok';
            }
        }
        $s = 'get var adr=' . $adr . ', value=\'' . $value . '\', ival=\'' . $ival . '\', host=' . $hostname . ' => ' . $e;
        $this->SendDebug(__FUNCTION__, $s, 0);
        return $ival;
    }

    public function GetValueFloat(string $adr): int|float|false|string|array|null
    {
        $hostname = $this->ReadPropertyString('hostname');

        $value = $this->getVal($adr, 'FLOAT');
        if ($value == false) {
            $fval = false;
            $e = 'error';
        } else {
            $fval = $this->decode_num($value);
            if ($fval == false) {
                $e = 'invalid';
            } else {
                $fval /= 100;
                $e = 'ok';
            }
        }
        $s = 'get var adr=' . $adr . ', value=\'' . $value . '\', fval=\'' . $fval . '\', host=' . $hostname . ' => ' . ($value ? 'ok' : 'failed');
        $this->SendDebug(__FUNCTION__, $s, 0);
        return $fval;
    }

    public function RunAction(string $data): int|float
    {
        $max_age = $this->ReadPropertyInteger('max_age');

        $time_start = microtime(true);
        $new_id = -1;
        if (IPS_SemaphoreEnter($this->SemaphoreID, self::$semaphoreTM)) {
            $new_actions = [];
            $n_unfinished = 0;
            $actions = $this->GetQueue();
            if ($actions != []) {
                foreach ($actions as $action) {
                    if ($action['creation'] < time() - $max_age) {
                        continue;
                    }
                    if ($action['id'] > $new_id) {
                        $new_id = $action['id'];
                    }
                    $new_actions[] = $action;
                    if (in_array($action['status'], ['pending', 'waiting'])) {
                        $n_unfinished++;
                    }
                }
            }
            $new_id = $new_id == -1 ? 1 : $new_id + 1;
            $s = @json_decode($data, true);
            if (is_array($s) == false) {
                $s = [];
            }
            $s['id'] = $new_id;
            if (isset($s['wait4reply']) == false) {
                $s['wait4reply'] = false;
            }
            $action = [
                'id'       => $new_id,
                'creation' => time(),
                'data'     => $s,
                'status'   => 'pending',
            ];
            $new_actions[] = $action;
            $n_unfinished++;
            $sdata = json_encode($new_actions);
            $this->SetValue('Queue', $sdata);
            $this->SetValue('UnfinishedActions', $n_unfinished);
            IPS_SemaphoreLeave($this->SemaphoreID);

            $s = '';
            $keys = ['mode', 'room', 'device', 'action', 'value', 'group', 'macro', 'variable'];
            foreach ($keys as $key) {
                if (isset($action['data'][$key])) {
                    $s .= ($s != '' ? ', ' : '') . $key . '=' . $action['data'][$key];
                }
            }
            $this->LogMessage('run action: id=' . $new_id . ', data=' . $s, KL_MESSAGE);
        } else {
            $this->SendDebug(__FUNCTION__, 'sempahore ' . $this->SemaphoreID . ' is not accessable', 0);
        }
        $duration = round(microtime(true) - $time_start, 2);
        $this->SendDebug(__FUNCTION__, 'duration=' . $duration . 's' . ($new_id != -1 ? ' => id=' . $new_id : ' => failed'), 0);
        if ($new_id != -1) {
            $this->Cycle();
        }
        return $new_id;
    }

    public function ExecuteCommand(string $room, string $device, string $action, string $value, bool $wait4reply)
    {
        $data = [
            'mode'       => 'executeCommand',
            'room'       => $room,
            'device'     => $device,
            'action'     => $action,
            'wait4reply' => $wait4reply
        ];
        if ($value != '') {
            $data['value'] = $value;
        }
        $this->SendDebug(__FUNCTION__, 'data=' . print_r($data, true), 0);
        return $this->RunAction(json_encode($data));
    }

    public function ExecuteMakro(string $group, string $macro, bool $wait4reply)
    {
        $data = [
            'mode'       => 'executeMacro',
            'group'      => $group,
            'macro'      => $macro,
            'wait4reply' => $wait4reply
        ];
        return $this->RunAction(json_encode($data));
    }

    public function GetState(string $room, string $device, string $variable, int $objID, bool $wait4reply)
    {
        $data = [
            'mode'       => 'getStatus',
            'room'       => $room,
            'device'     => $device,
            'variable'   => $variable,
            'objID'      => $objID,
            'wait4reply' => $wait4reply
        ];
        return $this->RunAction(json_encode($data));
    }

    private function CheckAction()
    {
        $hostname = $this->ReadPropertyString('hostname');
        $task_ident = $this->ReadPropertyString('task_ident');
        $max_wait = $this->ReadPropertyInteger('max_wait');
        $max_age = $this->ReadPropertyInteger('max_age');

        $r = true;
        $total_duration = 0;
        while (true) {
            $ac = '';
            $id = '';
            $waiting = false;
            $time_start = microtime(true);
            if (IPS_SemaphoreEnter($this->SemaphoreID, self::$semaphoreTM)) {
                $actions = $this->GetQueue();
                if ($actions == []) {
                    IPS_SemaphoreLeave($this->SemaphoreID);
                    break;
                }
                foreach ($actions as $action) {
                    if ($action['status'] == 'waiting' && isset($action['microtime'])) {
                        $mt = (microtime(true) - $action['microtime']);
                        if ($mt > $max_wait) {
                            continue;
                        }
                        $waiting = true;
                        $id = $action['id'];
                    }
                }
                $new_actions = [];
                $n_unfinished = 0;
                $ts = time() - $max_age;

                foreach ($actions as $action) {
                    if ($action['creation'] < $ts) {
                        continue;
                    }
                    if (isset($action['microtime'])) {
                        $mt = (microtime(true) - $action['microtime']);
                        if ($mt > $max_wait) {
                            $action['status'] = 'overdue';
                            $action['duration'] = $mt;
                            unset($action['microtime']);
                        }
                    }
                    if ($action['status'] == 'pending' && $waiting == false && $id == '') {
                        $ac = $action;
                        $action['status'] = 'waiting';
                        $action['microtime'] = microtime(true);
                        $id = $action['id'];
                    }
                    if (in_array($action['status'], ['pending', 'waiting'])) {
                        $n_unfinished++;
                    }
                    $new_actions[] = $action;
                }
                $sdata = $new_actions != [] ? json_encode($new_actions) : '';
                if ($sdata != $this->GetValue('Queue')) {
                    $this->SetValue('Queue', $sdata);
                }
                if ($n_unfinished != $this->GetValue('UnfinishedActions')) {
                    $this->SetValue('UnfinishedActions', $n_unfinished);
                }
                IPS_SemaphoreLeave($this->SemaphoreID);
                $ok = true;
            } else {
                $this->SendDebug(__FUNCTION__, 'sempahore ' . $this->SemaphoreID . ' is not accessable', 0);
                $ok = false;
            }
            $total_duration += round(microtime(true) - $time_start, 2);
            if ($total_duration > 10 && $waiting) {
                $this->SendDebug(__FUNCTION__, 'total_duration=' . $total_duration . ' => abort', 0);
                $ok = false;
            }
            if ($ok == false) {
                break;
            }
            if ($id == '') {
                $this->SendDebug(__FUNCTION__, 'no more pending id\'s => finish', 0);
                break;
            }
            if ($waiting) {
                IPS_Sleep(100);
            } else {
                $s = '';
                $keys = ['mode', 'room', 'device', 'action', 'value', 'group', 'macro', 'variable'];
                foreach ($keys as $key) {
                    if (isset($ac['data'][$key])) {
                        $s .= ($s != '' ? ', ' : '') . $key . '=' . $ac['data'][$key];
                    }
                }
                $this->LogMessage('trigger action: id=' . $id . ', ' . $s, KL_MESSAGE);
                $r = $this->CallTask($task_ident);
                $this->SendDebug(__FUNCTION__, 'call task' . ': id=' . $id . ', action=' . print_r($ac, true) . ', r=' . $r, 0);
                break;
            }
        }
        return $r;
    }

    private function Callback($args): void
    {
        $max_age = $this->ReadPropertyInteger('max_age');

        $mode = (string) ($args['mode'] ?? '');
        if (in_array($mode, ['status', 'value'])) {
            $id = (string) ($args['id'] ?? '');
            $status = (string) ($args['status'] ?? '');
            if (preg_match('/^\d{1,9}$/', $id) !== 1 || in_array($status, ['ok', 'fail']) == false) {
                $this->SendDebug(__FUNCTION__, 'mode=' . $mode . ': invalid id \'' . $id . '\' or status \'' . $status . '\'', 0);
                http_response_code(400);
                die('Bad request');
            }
        }
        switch ($mode) {
            case 'query':
                $data = '';
                $ret = '';
                if (IPS_SemaphoreEnter($this->SemaphoreID, self::$semaphoreTM)) {
                    $ac = '';
                    $id = '';
                    $actions = $this->GetQueue();
                    if ($actions != []) {
                        foreach ($actions as $action) {
                            if ($action['status'] == 'waiting') {
                                $ac = $action;
                                $id = $action['id'];
                                $data = $action['data'];
                                break;
                            }
                        }
                    }
                    if ($id != '' && ($data['wait4reply'] ?? false) == false) {
                        $new_actions = [];
                        $n_unfinished = 0;
                        foreach ($actions as $action) {
                            if (isset($action['id']) == false) {
                                continue;
                            }
                            if ($action['creation'] < time() - $max_age) {
                                continue;
                            }
                            if ($action['id'] == $id) {
                                $action['status'] = 'done';
                                if (isset($action['microtime'])) {
                                    $action['duration'] = round(microtime(true) - $action['microtime'], 2);
                                    unset($action['microtime']);
                                }
                                $ac = $action;
                            }
                            $new_actions[] = $action;
                            if (in_array($action['status'], ['pending', 'waiting'])) {
                                $n_unfinished++;
                            }
                        }
                        $sdata = $new_actions != [] ? json_encode($new_actions) : '';
                        $this->SetValue('Queue', $sdata);
                        $this->SetValue('UnfinishedActions', $n_unfinished);
                    }
                    IPS_SemaphoreLeave($this->SemaphoreID);
                    $ret = $data != '' ? json_encode($data) : '';
                    $this->SendDebug(__FUNCTION__, 'mode=' . $mode . ', id=' . $id . ', action=' . print_r($ac, true), 0);
                    $this->LogMessage($mode . '-reply: id=' . $id . ', data=' . $ret, KL_MESSAGE);
                } else {
                    $this->SendDebug(__FUNCTION__, 'mode=' . $mode . ': sempahore ' . $this->SemaphoreID . ' is not accessable', 0);
                }
                echo $ret;
                break;
            case 'status':
                $id = (int) $args['id'];
                $err = substr((string) ($args['err'] ?? ''), 0, self::$maxReplyLength);
                if (IPS_SemaphoreEnter($this->SemaphoreID, self::$semaphoreTM)) {
                    $ac = [];
                    $new_actions = [];
                    $n_unfinished = 0;
                    $actions = $this->GetQueue();
                    foreach ($actions as $action) {
                        if ($action['creation'] < time() - $max_age) {
                            continue;
                        }
                        // nur die Antwort auf eine gestartete und noch offene Aktion annehmen
                        // ('done': bei wait4reply=false schon beim Abruf durch den Task quittiert, die Antwort kommt danach)
                        if ($action['id'] == $id && in_array($action['status'], ['waiting', 'overdue', 'done'])) {
                            $action['status'] = $status;
                            if ($err != '') {
                                $action['err'] = $err;
                            }
                            if (isset($action['microtime'])) {
                                $action['duration'] = round(microtime(true) - $action['microtime'], 2);
                                unset($action['microtime']);
                            }
                            $ac = $action;
                        }
                        $new_actions[] = $action;
                        if (in_array($action['status'], ['pending', 'waiting'])) {
                            $n_unfinished++;
                        }
                    }
                    $sdata = $new_actions != [] ? json_encode($new_actions) : '';
                    $this->SetValue('Queue', $sdata);
                    $this->SetValue('UnfinishedActions', $n_unfinished);
                    IPS_SemaphoreLeave($this->SemaphoreID);
                    $this->SendDebug(__FUNCTION__, 'mode=' . $mode . ', id=' . $id . ', status=' . $status . ', err=' . $err . ', action=' . print_r($ac, true), 0);
                    if ($ac == []) {
                        $this->SendDebug(__FUNCTION__, 'no open action with id ' . $id . ' => ignore', 0);
                    } elseif ($err != '') {
                        $this->LogMessage('task failed: err=' . $err . ', action=' . print_r($ac, true), KL_WARNING);
                    }
                    if ($ac != []) {
                        $this->LogMessage($mode . '-reply: id=' . $id . ', status=' . $status . ($err != '' ? ', err=' . $err : ''), KL_MESSAGE);
                    }
                } else {
                    $this->SendDebug(__FUNCTION__, 'mode=' . $mode . ', id=' . $id . ': sempahore ' . $this->SemaphoreID . ' is not accessable', 0);
                }
                break;
            case 'value':
                $id = (int) $args['id'];
                $value = substr((string) ($args['value'] ?? ''), 0, self::$maxReplyLength);
                if (IPS_SemaphoreEnter($this->SemaphoreID, self::$semaphoreTM)) {
                    $ac = [];
                    $actions = $this->GetQueue();
                    $new_actions = [];
                    $n_unfinished = 0;
                    foreach ($actions as $action) {
                        if ($action['creation'] < time() - $max_age) {
                            continue;
                        }
                        // nur die Antwort auf eine gestartete und noch offene Aktion annehmen
                        // ('done': bei wait4reply=false schon beim Abruf durch den Task quittiert, die Antwort kommt danach)
                        if ($action['id'] == $id && in_array($action['status'], ['waiting', 'overdue', 'done'])) {
                            $action['status'] = $status;
                            $action['value'] = $value;
                            if (isset($action['microtime'])) {
                                $action['duration'] = round(microtime(true) - $action['microtime'], 2);
                                unset($action['microtime']);
                            }
                            $ac = $action;
                        }
                        $new_actions[] = $action;
                        if (in_array($action['status'], ['pending', 'waiting'])) {
                            $n_unfinished++;
                        }
                    }
                    $sdata = $new_actions != [] ? json_encode($new_actions) : '';
                    $this->SetValue('Queue', $sdata);
                    $this->SetValue('UnfinishedActions', $n_unfinished);
                    IPS_SemaphoreLeave($this->SemaphoreID);
                    $this->SendDebug(__FUNCTION__, 'mode=' . $mode . ', id=' . $id . ', status=' . $status . ', value=' . $value . ', action=' . print_r($ac, true), 0);
                    if ($ac == []) {
                        $this->SendDebug(__FUNCTION__, 'no open action with id ' . $id . ' => ignore', 0);
                    } else {
                        $this->LogMessage($mode . '-reply: id=' . $id . ', status=' . $status . ', value=' . $value, KL_MESSAGE);
                    }

                    $objID = (int) ($ac['data']['objID'] ?? OBJECTID_INVALID);
                    if ($ac == [] || $this->IsValidID($objID) == false) {
                        // kein Ziel
                    } elseif (IPS_ObjectExists($objID) == false) {
                        $this->SendDebug(__FUNCTION__, 'object ' . $objID . ' does not exist', 0);
                        $this->LogMessage('value-reply: id=' . $id . ', object ' . $objID . ' does not exist', KL_WARNING);
                    } else {
                        $obj = IPS_GetObject($objID);
                        if ($obj['ObjectType'] == OBJECTTYPE_VARIABLE) {
                            $var = IPS_GetVariable($objID);
                            switch ($var['VariableType']) {
                                case VARIABLETYPE_BOOLEAN:
                                    switch (strtolower($value)) {
                                        case 'on':
                                            $bval = true;
                                            break;
                                        case 'off':
                                            $bval = false;
                                            break;
                                        default:
                                            $bval = boolval($value);
                                            break;
                                    }
                                    $this->SendDebug(__FUNCTION__, 'SetValueBoolean(' . $objID . ', ' . $bval . ')', 0);
                                    SetValueBoolean($objID, $bval);
                                    break;
                                case VARIABLETYPE_INTEGER:
                                    $ival = intval($value);
                                    $this->SendDebug(__FUNCTION__, 'SetValueInteger(' . $objID . ', ' . $ival . ')', 0);
                                    SetValueInteger($objID, $ival);
                                    break;
                                case VARIABLETYPE_FLOAT:
                                    $fval = floatval($value);
                                    $this->SendDebug(__FUNCTION__, 'SetValueFloat(' . $objID . ', ' . $fval . ')', 0);
                                    SetValueFloat($objID, $fval);
                                    break;
                                case VARIABLETYPE_STRING:
                                    $sval = strval($value);
                                    $this->SendDebug(__FUNCTION__, 'SetValueString(' . $objID . ', "' . $sval . '")', 0);
                                    SetValueString($objID, $sval);
                                    break;
                                default:
                                    $this->SendDebug(__FUNCTION__, 'unsupported type of variable ' . print_r($var, true), 0);
                                    break;
                            }
                        } elseif ($obj['ObjectType'] == OBJECTTYPE_SCRIPT) {
                            IPS_RunScriptEx($objID, ['status' => $ac['status'], 'value' => $ac['value']]);
                        } else {
                            $this->SendDebug(__FUNCTION__, 'unsupported type of object ' . print_r($obj, true), 0);
                        }
                    }
                } else {
                    $this->SendDebug(__FUNCTION__, 'mode=' . $mode . ', id=' . $id . ': sempahore ' . $this->SemaphoreID . ' is not accessable', 0);
                }
                break;
            default:
                $this->SendDebug(__FUNCTION__, 'unknown mode \'' . $mode . '\'', 0);
                http_response_code(400);
                die('Bad request');
        }
    }

    public function GetActionStatus(int $id, int $max_wait)
    {
        $ret = '';
        $time_start = microtime(true);
        while (true) {
            $actions = $this->GetQueue();
            if ($actions != []) {
                foreach ($actions as $action) {
                    if ($action['id'] == $id) {
                        if (in_array($action['status'], ['pending', 'waiting']) == false) {
                            $ret = $action['status'];
                        }
                        break;
                    }
                }
            }
            if ((microtime(true) - $time_start) >= $max_wait) {
                break;
            }
            if ($ret != '') {
                break;
            }
            IPS_Sleep(250);
        }

        $duration = round(microtime(true) - $time_start, 2);
        $this->SendDebug(__FUNCTION__, 'id=' . $id . ', status=' . $ret . ', duration=' . $duration, 0);
        return $ret;
    }
}
