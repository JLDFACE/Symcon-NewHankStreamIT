# Symcon-NewHankStreamIT

IP-Symcon Modul zur Steuerung des **NewHank Stream IT** Streaming-Vorverstärkers
(Linkplay A31) über die HTTP-API.

## Funktionen

- Transport: Play, Pause, Stopp, Vor/Zurück
- Lautstärke (0–100 %) und Stummschaltung
- Quellenwahl: Netzwerk, Bluetooth, Line-In, Optical, USB
- Presets 1–10 (wie in der 4STREAM-App hinterlegt)
- Stream-URL direkt abspielen (Internetradio)
- Statusanzeige: Wiedergabestatus, Titel, Interpret, Album, Position
- Zyklisches Polling + schnelles Burst-Polling nach Bedienaktionen

## Installation

1. Modul über die Module-Control mit dieser Repository-URL hinzufügen
2. Instanz **NewHank Stream IT** anlegen
3. Host eintragen. Das Gerät hängt an DHCP und wechselt die IP – deshalb
   besser den mDNS-Namen verwenden (`<Werksname>.local`, z. B.
   `STREAMIT3_D397.local`) und zusätzlich eine DHCP-Reservierung im Router
   setzen. Der Werksname steht im Feld `ssid` von `getStatusEx` und ist
   unabhängig vom über `SetDeviceName` gesetzten Namen.
4. Abfrageintervall wählen (Standard: 10 s, 0 = Polling aus)

## Voraussetzungen

- IP-Symcon ab Version 7.0
- NewHank Stream IT / Stream IT 2 / Stream IT 3 im selben Netzwerk erreichbar
  (die HTTP-API auf Port 80 benötigt keine Anmeldung)

## Öffentliche Funktionen (Prefix `NHSIT`)

```php
NHSIT_Poll(int $id);
NHSIT_Play(int $id);
NHSIT_Pause(int $id);
NHSIT_Stop(int $id);
NHSIT_NextTrack(int $id);
NHSIT_PreviousTrack(int $id);
NHSIT_SetVolume(int $id, int $volume);        // 0-100
NHSIT_SetMute(int $id, bool $mute);
NHSIT_SelectSource(int $id, string $mode);    // wifi|bluetooth|line-in|optical|udisk
NHSIT_PlayPreset(int $id, int $preset);       // 1-10
NHSIT_PlayURL(int $id, string $url);
NHSIT_StartBTPairing(int $id);                // Gerät für Handys sichtbar machen
NHSIT_DisconnectBT(int $id);                  // verbundenen BT-Client trennen (RAKOIT)
NHSIT_ReconnectBT(int $id);                   // letzten BT-Client wieder verbinden
NHSIT_SetDeviceName(int $id, string $name);   // Name für UPnP/AirPlay/4STREAM (NICHT Bluetooth)
NHSIT_StartBTDiscovery(int $id, int $seconds);
NHSIT_GetBTDiscoveryResult(int $id);          // JSON des letzten Scans
NHSIT_GetBTStatus(int $id);                   // JSON {"status":n,"server":n}
NHSIT_SendRawCommand(int $id, string $command);
```

## Bluetooth

**Pairing anstoßen:** `NHSIT_StartBTPairing($id)` bzw. der Button
„Pairing starten" schaltet auf die Quelle Bluetooth, trennt einen verbundenen
Client (`BTC:0`) und drückt anschließend die Pairing-Taste (`MCUKeyBtPair`).

Einschränkung aus der Messreihe vom 2026-08-03: Sichtbar wurde das Gerät im
BT-Scan nur, wenn beim Auslösen ein Client verbunden war. Ohne verbundenes
Handy blieb es in allen Versuchen unsichtbar — auch direkt nach einem Reboot.
Die Pairing-Taste öffnet das Sichtbarkeitsfenster offenbar nur beim Trennen.

**Verbindungsstatus:** Die Variable „Bluetooth verbunden" wird über den
RAKOIT-Kanal (`BTC`) gefüllt. Das ist der einzige belastbare Indikator —
`getbtstatus` der HTTP-API liefert konstant denselben Wert, unabhängig davon
ob ein Client verbunden ist.

**Bekannte Einschränkung — der Bluetooth-Name ist nicht änderbar.** Das Gerät
sendet den fest einprogrammierten Namen **`Stream IT 3`**. Am 2026-08-03 per
BT-Inquiry-Scan gemessen und über alle Wege erfolglos getestet: HTTP
`setDeviceName`, RAKOIT `NAM` und jeweils zusätzlich mit Reboot.
`SetDeviceName` wirkt ausschließlich auf UPnP/DLNA, AirPlay und die
4STREAM-App.

## Hinweis zur Lautstärke

Das Gerät führt **pro Quelle eine eigene Lautstärke** (Bluetooth und Netzwerk
haben getrennte Pegel). Nach einem Quellenwechsel zeigt das Modul nach dem
nächsten Poll den Pegel der aktiven Quelle an.

---
FACE GmbH
