<?php
/**
 * Les deux fichiers par lesquels iOS et Android confient à l'application Caisse mobile l'adresse de retour
 * de sa connexion, `/caisse-mobile/oauth` : le système ne l'ouvre dans l'appli que si le domaine la revendique pour
 * elle. Chaque domaine les sert, comme `/robots.txt`, et l'adresse de retour se bâtit sur celui de l'installation
 * (`\Lime::getUrl()`). Les signatures sont celles de `MainSetting::$mobileAndroidFingerprints` et
 * `MainSetting::$mobileAppleTeam`.
 *
 * Une valeur vide vaut une absence de réglage. Une installation sans signature sert quand même les deux fichiers,
 * vides : `[]` pour Android, des listes vides pour iOS. Un document valide qui ne revendique rien est une réponse que
 * les deux systèmes lisent comme telle, et la page répond de la même façon partout, sans lire l'environnement.
 */
new Page()
	->get('/.well-known/apple-app-site-association', function($data) {

		$team = (\main\MainSetting::$mobileAppleTeam === '') ? NULL : \main\MainSetting::$mobileAppleTeam;

		$apps = [];
		$details = [];

		if($team !== NULL) {

			$app = $team.'.'.\main\MainSetting::MOBILE_APP;

			$apps[] = $app;
			$details[] = [
				'appIDs' => [$app],
				'components' => [
					['/' => '/caisse-mobile/oauth'],
				],
			];

		}

		$content = [
			'applinks' => [
				'details' => $details,
			],
			'webcredentials' => [
				'apps' => $apps,
			],
		];

		throw new DataAction(json_encode($content, JSON_UNESCAPED_SLASHES), 'application/json');

	})
	->get('/.well-known/assetlinks.json', function($data) {

		$fingerprints = array_values(array_filter(\main\MainSetting::$mobileAndroidFingerprints, fn(string $fingerprint) => $fingerprint !== ''));

		$content = [];

		if($fingerprints !== []) {

			$content[] = [
				'relation' => ['delegate_permission/common.handle_all_urls'],
				'target' => [
					'namespace' => 'android_app',
					'package_name' => \main\MainSetting::MOBILE_APP,
					'sha256_cert_fingerprints' => $fingerprints,
				],
			];

		}

		throw new DataAction(json_encode($content, JSON_UNESCAPED_SLASHES), 'application/json');

	});
?>
