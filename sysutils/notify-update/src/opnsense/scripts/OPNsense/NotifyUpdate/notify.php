#!/usr/local/bin/php
<?php

/**
 *    Copyright (C) 2026 Brendan Davidson
 *
 *    All rights reserved.
 *
 *    Redistribution and use in source and binary forms, with or without
 *    modification, are permitted provided that the following conditions are met:
 *
 *    1. Redistributions of source code must retain the above copyright notice,
 *       this list of conditions and the following disclaimer.
 *
 *    2. Redistributions in binary form must reproduce the above copyright
 *       notice, this list of conditions and the following disclaimer in the
 *       documentation and/or other materials provided with the distribution.
 *
 *    THIS SOFTWARE IS PROVIDED ``AS IS'' AND ANY EXPRESS OR IMPLIED WARRANTIES,
 *    INCLUDING, BUT NOT LIMITED TO, THE IMPLIED WARRANTIES OF MERCHANTABILITY
 *    AND FITNESS FOR A PARTICULAR PURPOSE ARE DISCLAIMED. IN NO EVENT SHALL THE
 *    AUTHOR BE LIABLE FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY,
 *    OR CONSEQUENTIAL DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF
 *    SUBSTITUTE GOODS OR SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS
 *    INTERRUPTION) HOWEVER CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN
 *    CONTRACT, STRICT LIABILITY, OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE)
 *    ARISING IN ANY WAY OUT OF THE USE OF THIS SOFTWARE, EVEN IF ADVISED OF THE
 *    POSSIBILITY OF SUCH DAMAGE.
 *
 */

/*
 * notify.php check|test
 *
 * Structure: event sources (firmwareStatus) build an event; the transport (postEvent) sends it.
 * The transport knows nothing about firmware. To add an event type, add a source that returns
 * the data for buildEvent() and call the same send path.
 *
 * Prints one JSON object {"status": ..., "message": ...} for the GUI and exits 0 on success or
 * nothing to do, 1 on failure.
 */

require_once('script/load_phalcon.php');
require_once('config.inc');

use OPNsense\Core\Backend;
use OPNsense\NotifyUpdate\NotifyUpdate;

const EVENT_FIRMWARE = 'firmware.update_available';
const STATE_FILE = '/var/db/notify-update/last.sha256';
const CONNECT_TIMEOUT = 10;
const TOTAL_TIMEOUT = 30;

openlog('notify-update', LOG_PID, LOG_USER);

function loadSettings()
{
    $general = (new NotifyUpdate())->general;
    return [
        'enabled' => (string)$general->Enabled === '1',
        'endpoint' => trim((string)$general->EndpointUrl),
        'token' => (string)$general->AuthToken,
        'extra_headers' => (string)$general->ExtraHeaders,
        'notify_once' => (string)$general->NotifyOnce === '1',
        'verify_tls' => (string)$general->VerifyTls === '1',
    ];
}

/**
 * Run the firmware check synchronously and return its result, the same way the GUI status does:
 * a probe followed by the product info, whose product_check holds /tmp/pkg_upgrade.json.
 */
function fetchFirmwareCheck()
{
    $backend = new Backend();
    $backend->configdRun('firmware probe');
    $product = json_decode(trim($backend->configdRun('firmware product')), true);
    if (!is_array($product) || !is_array($product['product_check'] ?? null)) {
        throw new RuntimeException(gettext('Firmware status is unavailable.'));
    }
    return $product['product_check'];
}

/**
 * Event source for firmware: reduce a firmware check to a status and a sorted package list.
 * Mirrors the status rules of FirmwareController::statusAction, without its GUI-only fields.
 * @return array with status (error|none|update|upgrade), message, packages, reboot
 */
function firmwareStatus(array $check)
{
    if (($check['connection'] ?? 'error') !== 'ok') {
        return firmwareResult('error', sprintf(gettext('Firmware check failed (connection: %s).'), $check['connection'] ?? 'error'));
    }
    if (($check['repository'] ?? 'error') !== 'ok') {
        return firmwareResult('error', sprintf(gettext('Firmware check failed (repository: %s).'), $check['repository'] ?? 'error'));
    }

    $packages = [];
    foreach ($check['new_packages'] ?? [] as $pkg) {
        $packages[$pkg['name']] = ['name' => $pkg['name'], 'current' => null, 'new' => $pkg['version']];
    }
    foreach ($check['reinstall_packages'] ?? [] as $pkg) {
        $packages[$pkg['name']] = ['name' => $pkg['name'], 'current' => $pkg['version'], 'new' => $pkg['version']];
    }
    foreach (['upgrade_packages', 'downgrade_packages'] as $key) {
        foreach ($check[$key] ?? [] as $pkg) {
            $packages[$pkg['name']] = ['name' => $pkg['name'], 'current' => $pkg['current_version'], 'new' => $pkg['new_version']];
        }
    }
    foreach ($check['remove_packages'] ?? [] as $pkg) {
        $packages[$pkg['name']] = ['name' => $pkg['name'], 'current' => $pkg['version'], 'new' => null];
    }

    if (!empty($packages)) {
        ksort($packages, SORT_NATURAL | SORT_FLAG_CASE);
        $count = count($packages);
        $message = $count == 1 ? gettext('1 update available.') : sprintf(gettext('%d updates available.'), $count);
        $reboot = ($check['needs_reboot'] ?? '0') === '1';
        return firmwareResult('update', $message, array_values($packages), $reboot);
    }

    $sets = [];
    foreach ($check['upgrade_sets'] ?? [] as $set) {
        $sets[$set['name']] = ['name' => $set['name'], 'current' => $set['current_version'], 'new' => $set['new_version']];
    }
    if (!empty($sets)) {
        ksort($sets, SORT_NATURAL | SORT_FLAG_CASE);
        $reboot = ($check['upgrade_needs_reboot'] ?? '0') === '1';
        return firmwareResult('upgrade', gettext('A release upgrade is available.'), array_values($sets), $reboot);
    }

    return firmwareResult('none', gettext('No updates are pending.'));
}

function firmwareResult($status, $message, array $packages = [], $reboot = false)
{
    return ['status' => $status, 'message' => $message, 'packages' => $packages, 'reboot' => $reboot];
}

/**
 * Build the common envelope every event shares.
 */
function buildEvent($type, $message, $data)
{
    return [
        'event' => $type,
        'host' => gethostname(),
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'message' => $message,
        'data' => $data,
    ];
}

/**
 * Transport: POST one event as JSON. Throws RuntimeException unless the endpoint answers 2xx.
 * Secrets (token, header values) are sent but never logged or returned.
 */
function postEvent(array $event, array $settings)
{
    if ($settings['endpoint'] === '') {
        throw new RuntimeException(gettext('No endpoint URL is configured.'));
    }

    $headers = ['Content-Type: application/json'];
    if ($settings['token'] !== '') {
        $headers[] = 'Authorization: Bearer ' . $settings['token'];
    }
    foreach (preg_split('/\R/', $settings['extra_headers']) as $line) {
        if (trim($line) !== '') {
            $headers[] = trim($line);
        }
    }

    $ch = curl_init($settings['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => CONNECT_TIMEOUT,
        CURLOPT_TIMEOUT => TOTAL_TIMEOUT,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => $settings['verify_tls'],
        CURLOPT_SSL_VERIFYHOST => $settings['verify_tls'] ? 2 : 0,
    ]);
    $body = curl_exec($ch);
    if ($body === false) {
        throw new RuntimeException(sprintf(gettext('Could not reach the endpoint: %s'), curl_error($ch)));
    }
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($code < 200 || $code > 299) {
        throw new RuntimeException(sprintf(gettext('The endpoint responded with HTTP %d.'), $code));
    }
    return $code;
}

/**
 * Stable fingerprint of a package set, used by notify-once to detect a changed set.
 */
function fingerprint(array $packages)
{
    $lines = [];
    foreach ($packages as $pkg) {
        $lines[] = implode(' ', [$pkg['name'], $pkg['current'] ?? '-', $pkg['new'] ?? '-']);
    }
    sort($lines, SORT_STRING);
    return hash('sha256', implode("\n", $lines));
}

function readState()
{
    return is_readable(STATE_FILE) ? trim((string)file_get_contents(STATE_FILE)) : '';
}

function writeState($fingerprint)
{
    $dir = dirname(STATE_FILE);
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    $tmp = STATE_FILE . '.tmp';
    if (file_put_contents($tmp, $fingerprint . "\n") === false || !rename($tmp, STATE_FILE)) {
        syslog(LOG_ERR, 'could not record sent state; the next run may send again');
    }
}

function clearState()
{
    if (file_exists(STATE_FILE)) {
        unlink(STATE_FILE);
    }
}

/**
 * Print the result for the GUI and the log, then exit.
 */
function finish($status, $message, $exitcode)
{
    $level = $exitcode === 0 ? LOG_NOTICE : LOG_ERR;
    syslog($level, "$status: $message");
    echo json_encode(['status' => $status, 'message' => $message], JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit($exitcode);
}

function runTest(array $settings)
{
    $host = gethostname();
    $event = buildEvent('test', sprintf(gettext('Test event from %s'), $host), (object)[]);
    $code = postEvent($event, $settings);
    finish('sent', sprintf(gettext('Test event sent to the endpoint (HTTP %d).'), $code), 0);
}

function runCheck(array $settings)
{
    if (!$settings['enabled']) {
        finish('skipped', gettext('Notifications are disabled.'), 0);
    }

    $status = firmwareStatus(fetchFirmwareCheck());
    if ($status['status'] === 'error') {
        finish('error', $status['message'], 1);
    }
    if ($status['status'] === 'none') {
        clearState();
        finish('none', $status['message'], 0);
    }

    $fingerprint = fingerprint($status['packages']);
    if ($settings['notify_once'] && readState() === $fingerprint) {
        finish('skipped', gettext('These pending updates were already reported.'), 0);
    }

    $host = gethostname();
    $message = $status['status'] === 'upgrade'
        ? sprintf(gettext('OPNsense upgrade available on %s'), $host)
        : sprintf(gettext('OPNsense updates available on %s'), $host);
    $event = buildEvent(EVENT_FIRMWARE, $message, [
        'status' => $status['status'],
        'status_message' => $status['message'],
        'reboot_required' => $status['reboot'],
        'packages' => $status['packages'],
    ]);
    postEvent($event, $settings);

    if ($settings['notify_once']) {
        writeState($fingerprint);
    }
    $count = count($status['packages']);
    $summary = $count == 1
        ? sprintf(gettext('Sent %s for 1 package.'), EVENT_FIRMWARE)
        : sprintf(gettext('Sent %s for %d packages.'), EVENT_FIRMWARE, $count);
    finish('sent', $summary, 0);
}

$mode = $argv[1] ?? '';
try {
    $settings = loadSettings();
    if ($mode === 'test') {
        runTest($settings);
    } elseif ($mode === 'check') {
        runCheck($settings);
    } else {
        finish('error', 'usage: notify.php check|test', 2);
    }
} catch (Throwable $e) {
    finish('error', $e->getMessage(), 1);
}
