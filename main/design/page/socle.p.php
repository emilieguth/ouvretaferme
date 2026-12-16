<?php
new Page(function($data) {

	$data->rules = \design\SocleLib::getRules(\design\SocleLib::read());
	$data->families = \design\SocleLib::getFamilies($data->rules);

	$data->family = \design\SocleLib::getUnited(GET('family'), $data->families);

	// Une famille qui n'existe pas sort en code 2, comme les refus de lime.php : un code 0 la ferait passer pour
	// une famille vide auprès de qui ne lit que le code de sortie
	if($data->family !== '' and array_key_exists($data->family, $data->families) === FALSE) {
		echo 'Aucune famille '.$data->family.' dans '.\design\SocleLib::FILE."\n";
		exit(2);
	}

})
	//   php framework/lime.php -e dev design/socle
	//   php framework/lime.php -e dev design/socle family=util-list
	//   php framework/lime.php -e dev design/socle:fragments family=util-list
	->cli('index', function($data) {

		if($data->family === '') {
			echo new \design\SocleUi()->getMap($data->rules, $data->families);
		} else {
			echo new \design\SocleUi()->getFamily($data->rules, $data->family, $data->families[$data->family]);
		}

	})
	->cli('fragments', function($data) {

		if($data->family === '') {
			echo "Famille attendue, family=<famille>\n";
			exit(2);
		}

		$fragments = \design\SocleLib::getFragments($data->rules, $data->families[$data->family]);

		echo new \design\SocleUi()->getFragments($data->rules, $data->family, $fragments);

	});
?>
