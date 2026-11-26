<?php

// Reads the settings in .env, which uses KEY="value" lines.
function loadEnv() {
	$env = parse_ini_file(__DIR__.'/.env', false, INI_SCANNER_RAW);

	if ($env === false) {
		http_response_code(500);
		exit('Could not read the .env file. Copy .env.example to .env and fill it in.');
	}

	return $env;
}
