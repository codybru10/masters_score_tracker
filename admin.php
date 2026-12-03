<?php

require_once __DIR__.'/env.php';

ini_set('error_log', '/tmp/leaderboard.log');
ini_set('display_errors', 'false');

$fnc = $_GET['event'];

switch ($fnc) {
	case 'addPlayer':
		admin::addPlayer();
		break;
	case 'resetGame':
		admin::resetGame();
		break;
	case 'addGolfer';
		admin::addGolfer();
		break;
	case 'removeGolfer':
		admin::removeGolfer();
		break;
	default:
		admin::defaultRun();
		break;
}

class admin {

	public static function defaultRun() {
		$mysqli = admin::connectToDB();

		$sql = "SELECT * FROM game_players";
		$result = $mysqli->query($sql);
		$num_players = $result->num_rows;

		// golfers in the current field, for the autocomplete
		$field = admin::getField();
		$assignments = array();

		$i = 1;
		$players = '';
		while ($row = $result->fetch_assoc()){
			if ($i % 2 != 0) {
				$players .= '<div class="row">';
			}

			// get assigned golfers
			$sql2 = "SELECT * 
					FROM assigned_golfers
					WHERE player_id = ?";
			$statement = $mysqli->prepare($sql2);
			$statement->bind_param(
				'i',
				$row['player_id']
			);
	
			$statement->execute();
			$result2 = $statement->get_result();
			// $result = $mysqli->query($sql);
			$list = '<ul>';
			while ($golfer = $result2->fetch_assoc()) {
				error_log(print_r($golfer, true));
				$assignments[] = array(
					'player_id' => (int) $golfer['player_id'],
					'golfer' => $golfer['golfer_name']
				);
				$list .= '<li>'.admin::escape($golfer['golfer_name']).'
					<button type="button" class="btn btn-link btn-sm text-danger remove-golfer" data-player-id="'.(int) $row['player_id'].'" data-golfer="'.admin::escape($golfer['golfer_name']).'" aria-label="Remove '.admin::escape($golfer['golfer_name']).'">&times;</button>
				</li>';
			}
			$list .= '</ul>';

			$players .= '<div class="card col-sm">
				<div class="card-body">
					<h3>'.admin::escape($row['player_name']).'</h3>
					'.$list.'
					<button type="button" class="btn-small player-val" data-toggle="modal" data-target="#exampleModal" value="'.$row['player_id'].'" data-player-name="'.admin::escape($row['player_name']).'">Add Golfer</button>
				</div>
			</div>';

			if ($i % 2 == 0) {
				$players .= '</div>';
			}

			$i++;
		}

		if ($num_players % 2 != 0) {
			$players .= '</div>';
		}

		include "admin.html";
	}

	public static function escape($value) {
		return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	public static function getField() {
		$curl = curl_init();

		curl_setopt_array($curl, array(
		CURLOPT_URL => "http://site.api.espn.com/apis/site/v2/sports/golf/leaderboard",
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_ENCODING => "",
		CURLOPT_MAXREDIRS => 10,
		CURLOPT_TIMEOUT => 30,
		CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
		CURLOPT_CUSTOMREQUEST => "GET",
		CURLOPT_POSTFIELDS => "",
		CURLOPT_HTTPHEADER => array(
			"Accept: application/json",
			"Cache-Control: no-cache",
			"Connection: keep-alive",
			"Content-Type: application/json",
			"Host: site.api.espn.com",
			"User-Agent: PostmanRuntime/7.11.0",
			"accept-encoding: gzip, deflate",
			"cache-control: no-cache",
			"cookie: SWID=5585BF87-D6BE-4E7F-CE7B-073F0CE0ADDE"
		),
		));

		$response = curl_exec($curl);
		$err = curl_error($curl);

		curl_close($curl);

		if ($err) {
			error_log($err);
			return array();
		}

		$data = json_decode($response, true);
		// Upcoming events ("pre" state) have no competitors yet, so default to an empty list.
		$competitors = $data['events'][0]['competitions'][0]['competitors'] ?? [];

		$field = array();
		foreach ($competitors as $competitor) {
			$field[] = $competitor['athlete']['displayName'];
		}
		sort($field);

		return $field;
	}

	public static function addPlayer() {
		error_log('adding');
		error_log(print_r($_POST, true));
		$mysqli = admin::connectToDB();

		$sql = "INSERT INTO game_players (player_name)
				VALUES (?)";
		$statement = $mysqli->prepare($sql);
		$statement->bind_param(
			's',
			$_POST['player']
		);

		$result = $statement->execute();
	}

	public static function resetGame() {
		error_log('reset');
		$mysqli = admin::connectToDB();

		$sql = "DELETE FROM game_players";
		$statement = $mysqli->prepare($sql);
		$result = $statement->execute();

		$sql = "DELETE FROM assigned_golfers";
		$statement = $mysqli->prepare($sql);
		$result = $statement->execute();
	}

	public static function addGolfer() {
		error_log('addGolfer()');
		error_log(print_r($_POST, true));

		$mysqli = admin::connectToDB();

		// insert only if no player already has this golfer
		$sql = "INSERT INTO assigned_golfers (golfer_name, player_id)
				SELECT ?, ? FROM DUAL
				WHERE NOT EXISTS (SELECT 1 FROM assigned_golfers WHERE golfer_name = ?)";
		$statement = $mysqli->prepare($sql);
		$statement->bind_param(
			'sis',
			$_POST['golfer'],
			$_POST['player_id'],
			$_POST['golfer']
		);

		$statement->execute();

		if ($statement->affected_rows === 0) {
			http_response_code(409);
			echo 'That golfer is already assigned to a player.';
		}
	}

	public static function removeGolfer() {
		$mysqli = admin::connectToDB();

		$sql = "DELETE FROM assigned_golfers WHERE golfer_name = ? AND player_id = ?";
		$statement = $mysqli->prepare($sql);
		$statement->bind_param(
			'si',
			$_POST['golfer'],
			$_POST['player_id']
		);

		$statement->execute();
	}

	public static function connectToDB() {
		$env = loadEnv();

		$mysqli_db = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);

		if ($mysqli_db -> connect_errno) {
			echo "Failed to connect to MySQL: " . $mysqli_db -> connect_error;
			exit();
		}

		return $mysqli_db;
	}
}