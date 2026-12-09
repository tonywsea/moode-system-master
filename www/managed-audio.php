<?php
/*
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once __DIR__ . '/inc/common.php';
require_once __DIR__ . '/inc/managed-audio.php';
require_once __DIR__ . '/inc/session.php';
require_once __DIR__ . '/inc/sql.php';

// Match the installed header's session on a fresh direct navigation.
$sessionId = phpSession('get_sessionid');
if (is_string($sessionId) && $sessionId !== '') {
	session_id($sessionId);
}
phpSession('open');
// The 10.3.7 preview image predates the common CSRF helper.
$nativeCsrf = function_exists('chkCsrfToken');
$tokenKey = $nativeCsrf ? 'csrf_token' : 'managed_audio_csrf_token';
if (empty($_SESSION[$tokenKey])) {
	$_SESSION[$tokenKey] = bin2hex(random_bytes(32));
}
$_csrf_token = managedAudioHtml($_SESSION[$tokenKey]);
$dbh = sqlConnect();
$profiles = managedAudioProfiles('/usr/share/camilladsp/configs');
[$revision, $preferences] = managedAudioRead($dbh);
$_notice = '';
$_validation = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$submitted = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
	if ($nativeCsrf) {
		chkCsrfToken($submitted);
	} elseif (!hash_equals($_SESSION[$tokenKey], $submitted)) {
		http_response_code(400);
		exit('Invalid form token. Reload System Master Volume.');
	}
	try {
		$postedRevision = $_POST['revision'] ?? '';
		if (!is_string($postedRevision) || !ctype_digit($postedRevision)
				|| (int)$postedRevision !== $revision) {
			throw new InvalidArgumentException('Settings changed. Review the current values and save again.');
		}
		$requested = managedAudioParse($_POST['config'] ?? null, $profiles, $preferences);
		if (($_POST['action'] ?? null) === 'validate') {
			foreach (managedAudioValidate($requested, '/usr/share/camilladsp/configs') as $source => $message) {
				$_validation .= '<li>' . managedAudioHtml($source . ' — ' . $message) . '</li>';
			}
			$_validation = '<ul>' . $_validation . '</ul>';
			$preferences = $requested;
			$_notice = 'Configuration checks complete. Review the results below.';
		} elseif (($_POST['action'] ?? null) === 'save') {
			if (!managedAudioSave($dbh, $revision, $requested)) {
				throw new InvalidArgumentException('Settings changed. Review the current values and save again.');
			}
			[$revision, $preferences] = managedAudioRead($dbh);
			$_notice = 'Commissioning settings saved.';
		} else {
			throw new InvalidArgumentException('Select Save or Validate profiles.');
		}
	} catch (InvalidArgumentException $error) {
		$_notice = $error->getMessage();
	} catch (RuntimeException $error) {
		$_notice = 'The requested check or save could not complete.';
	}
}
$_SESSION['config_back_link'] = '/snd-config.php';
phpSession('close');

$_revision = managedAudioHtml($revision);
$_notice = managedAudioHtml($_notice);
$_value = array_map('managedAudioHtml', $preferences);
$_target = managedAudioTarget($preferences);
$_target_display = $_target === null ? 'Uncommissioned' : managedAudioHtml($_target) . ' dB';
$_unmuted_selected = $preferences['muted'] ? '' : 'selected';
$_muted_selected = $preferences['muted'] ? 'selected' : '';
$_variable_selected = $preferences['mpd_fixed_unity'] ? '' : 'selected';
$_unity_selected = $preferences['mpd_fixed_unity'] ? 'selected' : '';
$_default_profiles = managedAudioOptions($profiles, $preferences['default_profile'], 'Built-in flat');
$_mpd_profiles = managedAudioOptions($profiles, $preferences['mpd_profile'], 'Use default');
$_qobuz_profiles = managedAudioOptions($profiles, $preferences['qobuz_profile'], 'Use default');
$_usb_profiles = managedAudioOptions($profiles, $preferences['usb_profile'], 'Use default');

$tpl = 'managed-audio.html';
include('header.php');
eval("echoTemplate(\"" . getTemplate("templates/$tpl") . "\");");
include('footer.min.php');
