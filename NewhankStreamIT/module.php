<?php

declare(strict_types=1);

/**
 * NewHank Stream IT – Streaming-Vorverstärker (Linkplay A31)
 *
 * Standalone Device Module (Type 3) – HTTP-Kommunikation über die
 * Linkplay-HTTP-API (httpapi.asp) auf Port 80.
 *
 * Getestet gegen: STREAMIT3, Firmware 4.6.415145 (A31, Release 20220427)
 *
 * API-Beispiele:
 *   GET http://<ip>/httpapi.asp?command=getPlayerStatus
 *   GET http://<ip>/httpapi.asp?command=setPlayerCmd:vol:50
 *
 * Hinweis: Title/Artist/Album in getPlayerStatus sind hex-kodiert (UTF-8).
 * Hinweis: Die Lautstärke ist pro Quelle (Netzwerk/Bluetooth/…) getrennt.
 *
 * @author  FACE GmbH
 * @version 1.0
 * @see     https://newhank.com/product/stream-it-3/
 */
class NewhankStreamIT extends IPSModule
{
    // ─── HTTP Constants ─────────────────────────────────────────────
    private const HTTP_TIMEOUT = 3; // seconds

    // ─── Player Commands (Linkplay HTTP API) ────────────────────────
    private const CMD_PLAYER_STATUS = 'getPlayerStatus';
    private const CMD_DEVICE_STATUS = 'getStatusEx';
    private const CMD_RESUME        = 'setPlayerCmd:resume';
    private const CMD_PAUSE         = 'setPlayerCmd:pause';
    private const CMD_STOP          = 'setPlayerCmd:stop';
    private const CMD_PREV          = 'setPlayerCmd:prev';
    private const CMD_NEXT          = 'setPlayerCmd:next';
    private const CMD_VOLUME        = 'setPlayerCmd:vol:';        // + 0-100
    private const CMD_MUTE          = 'setPlayerCmd:mute:';       // + 0/1
    private const CMD_PLAY_URL      = 'setPlayerCmd:play:';       // + URL
    private const CMD_SWITCHMODE    = 'setPlayerCmd:switchmode:'; // + wifi|bluetooth|line-in|optical|udisk
    private const CMD_PRESET        = 'MCUKeyShortClick:';        // + 1-10

    // ─── Bluetooth Commands (am STREAMIT3 FW 4.6 verifiziert) ───────
    private const CMD_BT_PAIR       = 'MCUKeyBtPair';             // Software-Pairing-Taste
    private const CMD_BT_STATUS     = 'getbtstatus';              // {"status":n,"server":n}
    private const CMD_BT_HISTORY    = 'getbthistory';             // gekoppelte Geräte
    private const CMD_BT_SCAN       = 'startbtdiscovery:';        // + Sekunden (Sender-Rolle)
    private const CMD_BT_SCANRESULT = 'getbtdiscoveryresult';
    private const CMD_SET_NAME      = 'setDeviceName:';           // + Name (gilt auch für BT)

    // ─── Source Values (Ident 'Source') ─────────────────────────────
    private const SOURCE_NETWORK   = 0;
    private const SOURCE_BLUETOOTH = 1;
    private const SOURCE_LINEIN    = 2;
    private const SOURCE_OPTICAL   = 3;
    private const SOURCE_USB       = 4;

    private const SOURCE_MODES = [
        self::SOURCE_NETWORK   => 'wifi',
        self::SOURCE_BLUETOOTH => 'bluetooth',
        self::SOURCE_LINEIN    => 'line-in',
        self::SOURCE_OPTICAL   => 'optical',
        self::SOURCE_USB       => 'udisk',
    ];

    // ─── Transport Values (Ident 'Transport') ───────────────────────
    private const TRANSPORT_PLAY  = 0;
    private const TRANSPORT_PAUSE = 1;
    private const TRANSPORT_STOP  = 2;
    private const TRANSPORT_PREV  = 3;
    private const TRANSPORT_NEXT  = 4;

    // ─── Playback Status Values (Ident 'Status') ────────────────────
    private const PB_STOP  = 0;
    private const PB_PLAY  = 1;
    private const PB_PAUSE = 2;
    private const PB_LOAD  = 3;

    // ─── Burst-Polling (nach User-Aktion) ───────────────────────────
    private const BURST_COUNT       = 6;   // Anzahl Zyklen
    private const BURST_INTERVAL_MS = 500; // Abstand

    // ─── Module Status Codes ────────────────────────────────────────
    private const STATUS_OK         = 102;
    private const STATUS_NO_HOST    = 200;
    private const STATUS_COMM_ERROR = 201;

    // ═══════════════════════════════════════════════════════════════
    //  LIFECYCLE
    // ═══════════════════════════════════════════════════════════════

    public function Create()
    {
        parent::Create();

        // ── Properties ──────────────────────────────────────────
        $this->RegisterPropertyString('Host', '');
        $this->RegisterPropertyInteger('PollInterval', 10); // seconds

        // ── Timer ───────────────────────────────────────────────
        $this->RegisterTimer('PollTimer', 0, 'NHSIT_Poll($_IPS["TARGET"]);');
        $this->RegisterTimer('BurstTimer', 0, 'NHSIT_BurstPoll($_IPS["TARGET"]);');

        // ── Profiles ────────────────────────────────────────────
        $this->EnsureProfiles();

        // ── Variables ───────────────────────────────────────────
        $this->RegisterVariableInteger('Status', 'Status', $this->GetProfileName('Status'), 10);

        $this->RegisterVariableInteger('Transport', 'Transport', $this->GetProfileName('Transport'), 20);
        $this->EnableAction('Transport');

        $this->RegisterVariableInteger('Volume', 'Lautstärke', $this->GetProfileName('Volume'), 30);
        $this->EnableAction('Volume');

        $this->RegisterVariableBoolean('Mute', 'Stumm', '~Switch', 40);
        $this->EnableAction('Mute');

        $this->RegisterVariableInteger('Source', 'Quelle', $this->GetProfileName('Source'), 50);
        $this->EnableAction('Source');

        $this->RegisterVariableInteger('Preset', 'Preset', $this->GetProfileName('Preset'), 60);
        $this->EnableAction('Preset');

        $this->RegisterVariableString('Title', 'Titel', '', 70);
        $this->RegisterVariableString('Artist', 'Interpret', '', 80);
        $this->RegisterVariableString('Album', 'Album', '', 90);
        $this->RegisterVariableString('Position', 'Position', '', 100);

        // Bluetooth & Gerätename
        $this->RegisterVariableInteger('BTPair', 'Bluetooth-Pairing', $this->GetProfileName('BTPair'), 110);
        $this->EnableAction('BTPair');

        $this->RegisterVariableString('DeviceName', 'Gerätename', '', 120);
        $this->EnableAction('DeviceName');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $host = trim($this->ReadPropertyString('Host'));

        if ($host === '') {
            $this->SetStatus(self::STATUS_NO_HOST);
            $this->SetTimerInterval('PollTimer', 0);
            $this->SetTimerInterval('BurstTimer', 0);
            return;
        }

        $interval = $this->ReadPropertyInteger('PollInterval');
        $this->SetTimerInterval('PollTimer', $interval * 1000);
        $this->SetStatus(self::STATUS_OK);

        if (IPS_GetKernelRunlevel() == KR_READY) {
            $this->UpdateDeviceSummary();
            $this->Poll();
        }
    }

    public function Destroy()
    {
        $prefix = 'NHSIT.' . $this->InstanceID . '.';
        foreach (IPS_GetVariableProfileList() as $p) {
            if (strpos($p, $prefix) === 0) {
                @IPS_DeleteVariableProfile($p);
            }
        }
        parent::Destroy();
    }

    // ═══════════════════════════════════════════════════════════════
    //  PUBLIC API (prefix functions)
    // ═══════════════════════════════════════════════════════════════

    /**
     * Poll the current player status and update all state variables.
     */
    public function Poll(): void
    {
        $resp = $this->SendCommand(self::CMD_PLAYER_STATUS);
        if ($resp === false) {
            $this->SetStatus(self::STATUS_COMM_ERROR);
            return;
        }

        $data = json_decode($resp, true);
        if (!is_array($data)) {
            $this->SendDebug(__FUNCTION__, 'Invalid JSON: ' . $resp, 0);
            $this->SetStatus(self::STATUS_COMM_ERROR);
            return;
        }

        $this->SetStatus(self::STATUS_OK);
        $this->ParsePlayerStatus($data);
    }

    /**
     * Burst-poll callback: fast re-polling after a user action so the
     * UI reflects the device state quickly (Bose SourceSelector pattern).
     */
    public function BurstPoll(): void
    {
        $count = (int)$this->GetBuffer('BurstCount');
        if ($count <= 1) {
            $this->SetTimerInterval('BurstTimer', 0);
        }
        $this->SetBuffer('BurstCount', (string)max(0, $count - 1));
        $this->Poll();
    }

    /**
     * Send a raw HTTP API command for testing/debugging.
     * Example: getPlayerStatus, setPlayerCmd:vol:50
     */
    public function SendRawCommand(string $Command): string
    {
        $resp = $this->SendCommand($Command);
        return ($resp !== false) ? $resp : 'ERROR: No response';
    }

    public function Play(): void
    {
        $this->SendCommand(self::CMD_RESUME);
        $this->StartBurstPolling();
    }

    public function Pause(): void
    {
        $this->SendCommand(self::CMD_PAUSE);
        $this->StartBurstPolling();
    }

    public function Stop(): void
    {
        $this->SendCommand(self::CMD_STOP);
        $this->StartBurstPolling();
    }

    public function PreviousTrack(): void
    {
        $this->SendCommand(self::CMD_PREV);
        $this->StartBurstPolling();
    }

    public function NextTrack(): void
    {
        $this->SendCommand(self::CMD_NEXT);
        $this->StartBurstPolling();
    }

    /**
     * Set volume 0-100. Note: the device keeps a separate volume per source.
     */
    public function SetVolume(int $Volume): void
    {
        $Volume = max(0, min(100, $Volume));
        $this->SendCommand(self::CMD_VOLUME . $Volume);
        $this->SetValueIfChanged('Volume', $Volume);
    }

    public function SetMute(bool $Mute): void
    {
        $this->SendCommand(self::CMD_MUTE . ($Mute ? '1' : '0'));
        $this->SetValueIfChanged('Mute', $Mute);
    }

    /**
     * Switch input source.
     * Valid: wifi, bluetooth, line-in, optical, udisk
     */
    public function SelectSource(string $Mode): void
    {
        if (!in_array($Mode, self::SOURCE_MODES, true)) {
            $this->SendDebug(__FUNCTION__, 'Invalid source: ' . $Mode, 0);
            return;
        }
        $this->SendCommand(self::CMD_SWITCHMODE . $Mode);
        $this->StartBurstPolling();
    }

    /**
     * Play a device preset (1-10, as stored via the 4STREAM app).
     */
    public function PlayPreset(int $Preset): void
    {
        if ($Preset < 1 || $Preset > 10) {
            $this->SendDebug(__FUNCTION__, 'Invalid preset: ' . $Preset, 0);
            return;
        }
        $this->SendCommand(self::CMD_PRESET . $Preset);
        $this->StartBurstPolling();
    }

    /**
     * Play a stream URL (e.g. internet radio, http://... audio stream).
     */
    public function PlayURL(string $URL): void
    {
        if ($URL === '') {
            return;
        }
        $this->SendCommand(self::CMD_PLAY_URL . $URL);
        $this->StartBurstPolling();
    }

    /**
     * Trigger Bluetooth pairing (software equivalent of the pair button).
     * Verified on STREAMIT3 FW 4.6: MCUKeyBtPair → OK
     */
    public function StartBTPairing(): void
    {
        $this->SendCommand(self::CMD_BT_PAIR);
        $this->StartBurstPolling();
    }

    /**
     * Set the device name. Applies to Bluetooth broadcast name,
     * AirPlay/DLNA and the 4STREAM app alike.
     */
    public function SetDeviceName(string $Name): void
    {
        $Name = trim($Name);
        if ($Name === '') {
            return;
        }
        $this->SendCommand(self::CMD_SET_NAME . rawurlencode($Name));
        $this->SetValueIfChanged('DeviceName', $Name);
        $this->UpdateDeviceSummary();
    }

    /**
     * Scan for nearby Bluetooth devices (transmitter role).
     * Result can be fetched afterwards via GetBTDiscoveryResult().
     */
    public function StartBTDiscovery(int $Seconds): void
    {
        $Seconds = max(1, min(30, $Seconds));
        $this->SendCommand(self::CMD_BT_SCAN . $Seconds);
    }

    /**
     * Returns the JSON result of the last Bluetooth discovery scan.
     */
    public function GetBTDiscoveryResult(): string
    {
        $resp = $this->SendCommand(self::CMD_BT_SCANRESULT);
        return ($resp !== false) ? $resp : '';
    }

    /**
     * Returns the Bluetooth status JSON ({"status":n,"server":n}).
     */
    public function GetBTStatus(): string
    {
        $resp = $this->SendCommand(self::CMD_BT_STATUS);
        return ($resp !== false) ? $resp : '';
    }

    // ═══════════════════════════════════════════════════════════════
    //  REQUEST ACTION (UI interactions)
    // ═══════════════════════════════════════════════════════════════

    public function RequestAction($Ident, $Value)
    {
        switch ($Ident) {
            case 'Transport':
                $this->HandleTransportAction((int)$Value);
                break;

            case 'Volume':
                $this->SetVolume((int)$Value);
                break;

            case 'Mute':
                $this->SetMute((bool)$Value);
                break;

            case 'Source':
                $mode = self::SOURCE_MODES[(int)$Value] ?? '';
                if ($mode !== '') {
                    $this->SelectSource($mode);
                    $this->SetValueIfChanged('Source', (int)$Value);
                }
                break;

            case 'Preset':
                $this->PlayPreset((int)$Value);
                $this->SetValueIfChanged('Preset', (int)$Value);
                break;

            case 'BTPair':
                $this->StartBTPairing();
                break;

            case 'DeviceName':
                $this->SetDeviceName((string)$Value);
                break;

            default:
                $this->SendDebug(__FUNCTION__, 'Unknown ident: ' . $Ident, 0);
        }
    }

    // ═══════════════════════════════════════════════════════════════
    //  PRIVATE: Transport handling
    // ═══════════════════════════════════════════════════════════════

    private function HandleTransportAction(int $Value): void
    {
        switch ($Value) {
            case self::TRANSPORT_PLAY:  $this->Play();          break;
            case self::TRANSPORT_PAUSE: $this->Pause();         break;
            case self::TRANSPORT_STOP:  $this->Stop();          break;
            case self::TRANSPORT_PREV:  $this->PreviousTrack(); break;
            case self::TRANSPORT_NEXT:  $this->NextTrack();     break;
        }
    }

    // ═══════════════════════════════════════════════════════════════
    //  PRIVATE: Status Parsing
    // ═══════════════════════════════════════════════════════════════

    /**
     * Parse the getPlayerStatus JSON payload.
     *
     * Relevant fields:
     *   status: stop|play|pause|load
     *   mode:   1=AirPlay 2=DLNA 10=Netzwerk 11=USB 31=Spotify
     *           40=Line-In 41=Bluetooth 43=Optical 99=Multiroom-Slave
     *   vol, mute, curpos, totlen (ms), Title/Artist/Album (hex-UTF-8)
     */
    private function ParsePlayerStatus(array $data): void
    {
        // Playback status
        $statusMap = [
            'stop'  => self::PB_STOP,
            'play'  => self::PB_PLAY,
            'pause' => self::PB_PAUSE,
            'load'  => self::PB_LOAD,
        ];
        $status = (string)($data['status'] ?? '');
        if (isset($statusMap[$status])) {
            $this->SetValueIfChanged('Status', $statusMap[$status]);
        }

        // Source (from playback mode)
        $mode = (int)($data['mode'] ?? -1);
        $source = $this->ModeToSource($mode);
        if ($source >= 0) {
            $this->SetValueIfChanged('Source', $source);
        }

        // Volume & Mute
        if (isset($data['vol'])) {
            $this->SetValueIfChanged('Volume', (int)$data['vol']);
        }
        if (isset($data['mute'])) {
            $this->SetValueIfChanged('Mute', (string)$data['mute'] === '1');
        }

        // Track metadata (hex encoded UTF-8)
        $this->SetValueIfChanged('Title', $this->DecodeHexString((string)($data['Title'] ?? '')));
        $this->SetValueIfChanged('Artist', $this->DecodeHexString((string)($data['Artist'] ?? '')));
        $this->SetValueIfChanged('Album', $this->DecodeHexString((string)($data['Album'] ?? '')));

        // Position
        $curpos = (int)($data['curpos'] ?? 0);
        $totlen = (int)($data['totlen'] ?? 0);
        $position = ($totlen > 0)
            ? $this->FormatMs($curpos) . ' / ' . $this->FormatMs($totlen)
            : '';
        $this->SetValueIfChanged('Position', $position);
    }

    /**
     * Map the Linkplay playback mode to our Source associations.
     * Returns -1 if the mode should not change the source display.
     */
    private function ModeToSource(int $mode): int
    {
        switch ($mode) {
            case 40: return self::SOURCE_LINEIN;
            case 41: return self::SOURCE_BLUETOOTH;
            case 43: return self::SOURCE_OPTICAL;
            case 11: return self::SOURCE_USB;
            case -1:
            case 99: return -1; // unknown / multiroom slave
            default: return self::SOURCE_NETWORK; // AirPlay, DLNA, Spotify, HTTP, ...
        }
    }

    /**
     * Decode Linkplay hex-encoded UTF-8 strings ("Unknown" → 556E6B6E6F776E).
     * Falls back to the raw value if it is not valid hex.
     */
    private function DecodeHexString(string $hex): string
    {
        if ($hex === '') {
            return '';
        }
        if ((strlen($hex) % 2) === 0 && ctype_xdigit($hex)) {
            $decoded = @hex2bin($hex);
            if ($decoded !== false && preg_match('//u', $decoded) === 1) {
                return ($decoded === 'Unknown' || $decoded === 'unknow') ? '' : $decoded;
            }
        }
        return $hex;
    }

    private function FormatMs(int $ms): string
    {
        $sec = intdiv($ms, 1000);
        return sprintf('%d:%02d', intdiv($sec, 60), $sec % 60);
    }

    // ═══════════════════════════════════════════════════════════════
    //  PRIVATE: HTTP Communication
    // ═══════════════════════════════════════════════════════════════

    /**
     * Send a command to the Linkplay HTTP API.
     *
     * @return string|false Response body or false on failure
     */
    private function SendCommand(string $command)
    {
        $host = trim($this->ReadPropertyString('Host'));
        if ($host === '') {
            $this->SendDebug('HTTP', 'No host configured', 0);
            return false;
        }

        $url = 'http://' . $host . '/httpapi.asp?command=' . str_replace(' ', '%20', $command);
        $this->SendDebug('TX', $command, 0);

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::HTTP_TIMEOUT);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::HTTP_TIMEOUT);

        $response = curl_exec($ch);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            $this->SendDebug('HTTP', 'Request failed: ' . $error, 0);
            $this->LogMessage('HTTP request to ' . $host . ' failed: ' . $error, KL_ERROR);
            return false;
        }

        $response = trim((string)$response);
        $this->SendDebug('RX', $response, 0);

        if ($response === 'unknown command' || $response === 'FAIL') {
            $this->SendDebug('HTTP', 'Device rejected command: ' . $command, 0);
            return false;
        }

        return $response;
    }

    /**
     * Read device info (getStatusEx) and show name + firmware as
     * instance summary in the object tree.
     */
    private function UpdateDeviceSummary(): void
    {
        $resp = $this->SendCommand(self::CMD_DEVICE_STATUS);
        if ($resp === false) {
            return;
        }
        $data = json_decode($resp, true);
        if (!is_array($data)) {
            return;
        }
        $name     = (string)($data['DeviceName'] ?? '');
        $firmware = (string)($data['firmware'] ?? '');
        if ($name !== '') {
            $this->SetSummary($name . ' (FW ' . $firmware . ')');
            $this->SetValueIfChanged('DeviceName', $name);
        }
    }

    // ═══════════════════════════════════════════════════════════════
    //  PRIVATE: Helpers
    // ═══════════════════════════════════════════════════════════════

    private function StartBurstPolling(): void
    {
        $this->SetBuffer('BurstCount', (string)self::BURST_COUNT);
        $this->SetTimerInterval('BurstTimer', self::BURST_INTERVAL_MS);
    }

    private function SetValueIfChanged(string $ident, $value): void
    {
        $vid = @$this->GetIDForIdent($ident);
        if ($vid === 0) {
            return;
        }
        $old = GetValue($vid);
        if (is_float($old) || is_float($value)) {
            if (round((float)$old, 3) === round((float)$value, 3)) {
                return;
            }
        } else {
            if ($old === $value) {
                return;
            }
        }
        $this->SetValue($ident, $value);
    }

    private function GetProfileName(string $suffix): string
    {
        return 'NHSIT.' . $this->InstanceID . '.' . $suffix;
    }

    private function EnsureProfiles(): void
    {
        $pStatus = $this->GetProfileName('Status');
        if (!IPS_VariableProfileExists($pStatus)) {
            IPS_CreateVariableProfile($pStatus, VARIABLETYPE_INTEGER);
            IPS_SetVariableProfileAssociation($pStatus, self::PB_STOP, 'Stopp', '', -1);
            IPS_SetVariableProfileAssociation($pStatus, self::PB_PLAY, 'Wiedergabe', '', 0x00CC00);
            IPS_SetVariableProfileAssociation($pStatus, self::PB_PAUSE, 'Pause', '', 0xFFAA00);
            IPS_SetVariableProfileAssociation($pStatus, self::PB_LOAD, 'Lädt...', '', 0x0088FF);
            IPS_SetVariableProfileIcon($pStatus, 'Information');
        }

        $pTransport = $this->GetProfileName('Transport');
        if (!IPS_VariableProfileExists($pTransport)) {
            IPS_CreateVariableProfile($pTransport, VARIABLETYPE_INTEGER);
            IPS_SetVariableProfileAssociation($pTransport, self::TRANSPORT_PLAY, 'Play', 'HollowArrowRight', 0x00CC00);
            IPS_SetVariableProfileAssociation($pTransport, self::TRANSPORT_PAUSE, 'Pause', 'Sleep', 0xFFAA00);
            IPS_SetVariableProfileAssociation($pTransport, self::TRANSPORT_STOP, 'Stopp', 'Cross', 0xFF0000);
            IPS_SetVariableProfileAssociation($pTransport, self::TRANSPORT_PREV, 'Zurück', 'HollowDoubleArrowLeft', -1);
            IPS_SetVariableProfileAssociation($pTransport, self::TRANSPORT_NEXT, 'Weiter', 'HollowDoubleArrowRight', -1);
            IPS_SetVariableProfileIcon($pTransport, 'Speaker');
        }

        $pVolume = $this->GetProfileName('Volume');
        if (!IPS_VariableProfileExists($pVolume)) {
            IPS_CreateVariableProfile($pVolume, VARIABLETYPE_INTEGER);
            IPS_SetVariableProfileValues($pVolume, 0, 100, 1);
            IPS_SetVariableProfileText($pVolume, '', ' %');
            IPS_SetVariableProfileIcon($pVolume, 'Intensity');
        }

        $pSource = $this->GetProfileName('Source');
        if (!IPS_VariableProfileExists($pSource)) {
            IPS_CreateVariableProfile($pSource, VARIABLETYPE_INTEGER);
            IPS_SetVariableProfileAssociation($pSource, self::SOURCE_NETWORK, 'Netzwerk', 'Network', -1);
            IPS_SetVariableProfileAssociation($pSource, self::SOURCE_BLUETOOTH, 'Bluetooth', 'Mobile', 0x0088FF);
            IPS_SetVariableProfileAssociation($pSource, self::SOURCE_LINEIN, 'Line-In', 'Melody', -1);
            IPS_SetVariableProfileAssociation($pSource, self::SOURCE_OPTICAL, 'Optical', 'Flame', -1);
            IPS_SetVariableProfileAssociation($pSource, self::SOURCE_USB, 'USB', 'Database', -1);
            IPS_SetVariableProfileIcon($pSource, 'ArrowRight');
        }

        $pBTPair = $this->GetProfileName('BTPair');
        if (!IPS_VariableProfileExists($pBTPair)) {
            IPS_CreateVariableProfile($pBTPair, VARIABLETYPE_INTEGER);
            IPS_SetVariableProfileAssociation($pBTPair, 0, 'Pairing starten', 'Link', 0x0088FF);
            IPS_SetVariableProfileIcon($pBTPair, 'Mobile');
        }

        $pPreset = $this->GetProfileName('Preset');
        if (!IPS_VariableProfileExists($pPreset)) {
            IPS_CreateVariableProfile($pPreset, VARIABLETYPE_INTEGER);
            for ($i = 1; $i <= 10; $i++) {
                IPS_SetVariableProfileAssociation($pPreset, $i, (string)$i, '', -1);
            }
            IPS_SetVariableProfileIcon($pPreset, 'Favorite');
        }
    }
}
