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
3. IP-Adresse des Geräts eintragen (DHCP-Reservierung im Router empfohlen!)
4. Abfrageintervall wählen (Standard: 10 s)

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
NHSIT_StartBTPairing(int $id);                // Bluetooth-Pairing auslösen
NHSIT_SetDeviceName(int $id, string $name);   // Name (auch BT-Broadcast-Name)
NHSIT_StartBTDiscovery(int $id, int $seconds);
NHSIT_GetBTDiscoveryResult(int $id);          // JSON des letzten Scans
NHSIT_GetBTStatus(int $id);                   // JSON {"status":n,"server":n}
NHSIT_SendRawCommand(int $id, string $command);
```

## Hinweis zur Lautstärke

Das Gerät führt **pro Quelle eine eigene Lautstärke** (Bluetooth und Netzwerk
haben getrennte Pegel). Nach einem Quellenwechsel zeigt das Modul nach dem
nächsten Poll den Pegel der aktiven Quelle an.

---
FACE GmbH
