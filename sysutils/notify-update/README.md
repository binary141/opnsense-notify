# os-notify-update

Sends webhook notifications over HTTP(S) when events happen on an OPNsense firewall.
The first event source is the firmware update check: when updates are pending, a JSON
event is POSTed to the endpoint you configure.

## Install

To install from the web GUI, see the [repository README](../../README.md). To build by hand:

Copy this directory into the `opnsense/plugins` tree as `sysutils/notify-update/`, then:

```sh
make package
pkg add work/pkg/os-notify-update-*.pkg
service configd restart
```

## Configure

1. Go to **Services → Notify Update Alerts**.
2. Enter the endpoint URL, optional bearer token and extra headers, then **Save**.
3. **Send test event** checks the endpoint. It uses the saved settings.
4. Go to **System → Settings → Cron** and add a job with the command **Notify firmware update check**.

Tokens and extra header values are stored in the configuration and shown masked in the GUI.
Clear the field to remove them.

## Payload

Every event is a JSON object:

```json
{
  "event": "firmware.update_available",
  "host": "fw01.example.lan",
  "timestamp": "2026-11-17T03:00:00Z",
  "message": "OPNsense updates available on fw01.example.lan",
  "data": {
    "status": "update",
    "status_message": "2 updates available.",
    "reboot_required": false,
    "packages": [{"name": "curl", "current": "8.1.0", "new": "8.2.0"}]
  }
}
```

The `test` event sends `"data": {}`. Requests carry `Content-Type: application/json`, plus
`Authorization: Bearer …` and the extra headers when configured.

With **Notify once** on, a scheduled check sends only when the set of pending packages changes.
When no updates are pending, the record is cleared, so the same set alerts again if it returns.

## Adding an event type

The transport does not depend on the event. To add one:

1. Write an event source in `src/opnsense/scripts/OPNsense/NotifyUpdate/notify.php` that
   returns the data for the new event.
2. Build it with `buildEvent($type, $message, $data)` and send it with `postEvent($event, $settings)`.
3. Add a `[name]` action to `actions_notifyupdate.conf` if it should be schedulable, and a
   `description:` line to make it selectable in Cron.

## Exit codes and logs

`notify.php check|test` prints `{"status": ..., "message": ...}` and exits 0 on success or
nothing to do, 1 on failure. Each run writes one syslog line; tokens and header values are never logged.
