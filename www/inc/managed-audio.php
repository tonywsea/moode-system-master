<?php
/*
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Commissioning preferences. The runtime master and admission state belong to
// the managed coordinator. Saving this record never starts a renderer or DSP.

function managedAudioDefaults($legacyQobuz = null) {
	return [
		'master_db' => null, 'ceiling_db' => null, 'startup_db' => null, 'muted' => true,
		'mpd_fixed_unity' => false, 'mpd_startup' => null, 'qobuz_startup' => $legacyQobuz,
		'default_profile' => null, 'mpd_profile' => null, 'qobuz_profile' => null, 'usb_profile' => null
	];
}

function managedAudioNumber($value, $minimum, $maximum, $integer = false) {
	if (!is_string($value)) {
		throw new InvalidArgumentException('Invalid volume value.');
	}
	$value = trim($value);
	if ($value === '') {
		return null;
	}
	$pattern = $integer ? '/\A\d+\z/D' : '/\A-?(?:\d+(?:\.\d+)?|\.\d+)\z/D';
	if (!preg_match($pattern, $value) || !is_finite((float)$value)
			|| (float)$value < $minimum || (float)$value > $maximum) {
		throw new InvalidArgumentException('Volume is outside the supported range.');
	}
	return $integer ? (int)$value : (float)$value;
}

function managedAudioProfiles($directory) {
	$profiles = [];
	foreach (glob($directory . '/*.{yml,yaml,json}', GLOB_BRACE) ?: [] as $path) {
		$name = basename($path);
		if ($name[0] !== '.' && $name !== '__quick_convolution__.yml'
				&& is_file($path) && !is_link($path) && !preg_match('/[\x00-\x1f\x7f]/', $name)) {
			$profiles[] = $name;
		}
	}
	natcasesort($profiles);
	return array_values($profiles);
}

function managedAudioParse($form, $profiles, $saved) {
	if (!is_array($form)) {
		throw new InvalidArgumentException('Invalid commissioning settings.');
	}
	$result = managedAudioDefaults();
	foreach (['master_db', 'ceiling_db', 'startup_db'] as $key) {
		$result[$key] = managedAudioNumber($form[$key] ?? '', -150, $key === 'master_db' ? 50 : 0);
	}
	foreach (['mpd_startup', 'qobuz_startup'] as $key) {
		$result[$key] = managedAudioNumber($form[$key] ?? '', 0, 100, true);
	}
	foreach (['muted', 'mpd_fixed_unity'] as $key) {
		if (!in_array($form[$key] ?? null, ['0', '1'], true)) {
			throw new InvalidArgumentException('Invalid commissioning option.');
		}
		$result[$key] = $form[$key] === '1';
	}
	foreach (['default_profile', 'mpd_profile', 'qobuz_profile', 'usb_profile'] as $key) {
		$name = $form[$key] ?? '';
		if ($name !== '' && !in_array($name, $profiles, true) && $name !== ($saved[$key] ?? null)) {
			throw new InvalidArgumentException('Select a stored CamillaDSP profile.');
		}
		$result[$key] = $name === '' ? null : $name;
	}
	return $result;
}

function managedAudioRead($dbh) {
	$exists = $dbh->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='cfg_managed_audio'")->fetchColumn();
	if ($exists) {
		$row = $dbh->query('SELECT revision, preferences FROM cfg_managed_audio WHERE id=1')->fetch(PDO::FETCH_ASSOC);
		if ($row) {
			return [(int)$row['revision'], json_decode($row['preferences'], true, 512, JSON_THROW_ON_ERROR)];
		}
	}
	$nativeExists = $dbh->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='cfg_qobuz'")->fetchColumn();
	$native = $nativeExists
		? $dbh->query("SELECT value FROM cfg_qobuz WHERE param='initial_volume'")->fetchColumn() : false;
	$legacyQobuz = (is_string($native) && ctype_digit($native) && (int)$native <= 100) ? (int)$native : null;
	return [0, managedAudioDefaults($legacyQobuz)];
}

function managedAudioSave($dbh, $expected, $preferences) {
	$dbh->exec('CREATE TABLE IF NOT EXISTS cfg_managed_audio (
		id INTEGER PRIMARY KEY CHECK(id=1), revision INTEGER NOT NULL, preferences TEXT NOT NULL)');
	$encoded = json_encode($preferences, JSON_THROW_ON_ERROR);
	if ($expected === 0) {
		$statement = $dbh->prepare(
			'INSERT OR IGNORE INTO cfg_managed_audio (id, revision, preferences) VALUES (1, 1, :preferences)'
		);
		$statement->execute([':preferences' => $encoded]);
	} else {
		$statement = $dbh->prepare(
			'UPDATE cfg_managed_audio SET revision=revision+1, preferences=:preferences WHERE id=1 AND revision=:revision'
		);
		$statement->execute([':preferences' => $encoded, ':revision' => $expected]);
	}
	return $statement->rowCount() === 1;
}

function managedAudioTarget($preferences) {
	if ($preferences['master_db'] === null || $preferences['ceiling_db'] === null) {
		return null;
	}
	return min($preferences['master_db'], $preferences['ceiling_db']);
}

function managedAudioHtml($value) {
	return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function managedAudioOptions($profiles, $selected, $blank) {
	$markup = '<option value="">' . managedAudioHtml($blank) . '</option>';
	if ($selected !== null && !in_array($selected, $profiles, true)) {
		$markup .= '<option selected value="' . managedAudioHtml($selected) . '">'
			. managedAudioHtml($selected) . ' (missing)</option>';
	}
	foreach ($profiles as $name) {
		$escaped = managedAudioHtml($name);
		$markup .= '<option value="' . $escaped . '"' . ($name === $selected ? ' selected' : '') . '>'
			. $escaped . '</option>';
	}
	return $markup;
}

function managedAudioCheckProfile($path) {
	$engine = '/usr/local/bin/camilladsp';
	$pin = 'bd0ec8f8f9111069fc67c983c66bd653323bf0170015607002e4fa10ba74b092';
	if (!is_file($engine) || !hash_equals($pin, (string)hash_file('sha256', $engine))) {
		return 'Configuration checking requires the verified preview engine.';
	}
	$io = [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
	$process = proc_open(['/usr/bin/timeout', '--kill-after=1s', '5s', $engine, '--check', $path],
		$io, $pipes, dirname($path));
	if (!is_resource($process)) {
		return 'The configuration checker could not be started.';
	}
	$status = proc_close($process);
	if ($status === 0) {
		return null;
	}
	return $status === 124 || $status === 137
		? 'The configuration check timed out.'
		: 'CamillaDSP rejected the configuration. Check the schema and coefficient paths for this engine version.';
}

function managedAudioValidate($preferences, $directory, $checker = 'managedAudioCheckProfile') {
	$results = [];
	$available = managedAudioProfiles($directory);
	$checks = [];
	foreach (['mpd' => 'MPD', 'qobuz' => 'Qobuz Connect', 'usb' => 'External USB'] as $source => $label) {
		$name = $preferences[$source . '_profile'] ?? $preferences['default_profile'];
		if ($name === null) {
			if ($source === 'usb') {
				$results[$label] = 'Select a stored profile with ALSA capture. The built-in flat example uses Stdin.';
				continue;
			}
			if (!array_key_exists('', $checks)) {
				$staged = tempnam(sys_get_temp_dir(), 'moode-flat-check-');
				if ($staged === false) {
					throw new RuntimeException('Could not prepare the flat example for checking.');
				}
				try {
					$config = ['devices' => [
						'samplerate' => 48000, 'chunksize' => 4096, 'queuelimit' => 1,
						'volume_ramp_time_ms' => 150,
						'capture' => ['type' => 'Stdin', 'channels' => 2, 'format' => 'S32_LE'],
						'playback' => ['type' => 'Alsa', 'channels' => 2, 'format' => 'S32_LE', 'device' => 'null']
					]];
					if ($preferences['ceiling_db'] !== null) {
						$config['devices']['volume_limit'] = $preferences['ceiling_db'];
					}
					if (file_put_contents($staged, json_encode($config, JSON_THROW_ON_ERROR)) === false) {
						throw new RuntimeException('Could not write the flat example for checking.');
					}
					$checks[''] = $checker($staged);
				} finally {
					unlink($staged);
				}
			}
			$results[$label] = $checks[''] ?? 'Built-in flat 48 kHz stereo example passed the configuration check.';
			continue;
		}
		if (!in_array($name, $available, true)) {
			$results[$label] = 'Stored profile is missing.';
			continue;
		}
		if (!array_key_exists($name, $checks)) {
			$path = $directory . '/' . $name;
			$parsed = @yaml_parse_file($path);
			if (!is_array($parsed) || !is_array($parsed['devices'] ?? null)) {
				$checks[$name] = ['capture' => null, 'playback' => null, 'error' => 'Invalid YAML or missing devices section.'];
			} else {
				$checks[$name] = [
					'capture' => $parsed['devices']['capture']['type'] ?? null,
					'playback' => $parsed['devices']['playback']['type'] ?? null,
					'error' => $checker($path)
				];
			}
		}
		$check = $checks[$name];
		$expected = $source === 'usb' ? 'Alsa' : 'Stdin';
		$results[$label] = $check['error'] ?? (
			$check['capture'] === $expected && $check['playback'] === 'Alsa'
				? 'Stored profile passed the configuration and capture-type checks.'
				: 'This source requires ' . $expected . ' capture and ALSA playback.'
		);
	}
	return $results;
}
