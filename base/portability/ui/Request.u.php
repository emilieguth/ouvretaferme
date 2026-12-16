<?php
namespace portability;

class RequestUi {

	/**
	 * Le bloc de la page des exports, sous l'ancre où mène le courriel. Une archive en préparation ne propose rien :
	 * une seconde demande n'en ferait pas une autre. Une carte seule prend toute la largeur, la grille de deux ne
	 * sert qu'à l'archive prête, qui en porte deux.
	 */
	public function export(Request $eRequest): string {

		$eStructure = $eRequest['structure'];

		$h = '<h3 class="mt-2" id="archive">'.s("L'archive intégrale").'</h3>';

		switch($eRequest['status']) {

			case Request::PREPARING :
				$h .= '<div class="util-deck util-deck-aside-below-xs-down">';
					$h .= \main\DesignUi::getDeckHead('hourglass-split', 'commercialisation', s("Archive en préparation"), self::getPreparing($eRequest), aside: self::getBadge('info', s("En préparation")));
				$h .= '</div>';
				break;

			case Request::READY :
				$h .= '<div class="util-cards util-cards-2">';
					$h .= '<a href="'.self::urlUnlock($eRequest).'" class="util-deck util-deck-aside-below-xs-down">';
						$h .= \main\DesignUi::getDeckHead('file-earmark-zip', 'commercialisation', s("Télécharger l'archive"), s("{size}, jusqu'au {date}", ['size' => \util\TextUi::size($eRequest['size']), 'date' => \util\DateUi::numeric($eRequest['expiresAt'], \util\DateUi::DATE)]), 'chevron-right', self::getBadge('success', s("Prête")));
					$h .= '</a>';
					$h .= self::getRequestEntry($eStructure, 'archive', s("Préparer une nouvelle archive"), s("Nous effaçons celle-ci et préparons la nouvelle dans la nuit."));
				$h .= '</div>';
				break;

			case Request::FAILED :
				$h .= self::getRequestEntry($eStructure, 'exclamation-triangle', s("Préparer l'archive"), s("Nous n'avons pas pu préparer l'archive demandée le {date}.", ['date' => \util\DateUi::numeric($eRequest['createdAt'], \util\DateUi::DAY_MONTH)]), self::getBadge('danger', s("Échec")));
				break;

			case Request::NONE :
				$h .= self::getRequestEntry($eStructure, 'archive', s("Préparer l'archive"), s("Les données de la structure en SQL, sans les fichiers envoyés, préparées la nuit suivant votre demande."));
				break;

		}

		return $h;

	}

	private static function getRequestEntry(\structure\Structure $eStructure, string $icon, string $title, string $text, ?string $aside = NULL): string {

		$h = '<a data-ajax="/portability/request:doCreate" post-structure="'.$eStructure['id'].'" class="util-deck util-deck-aside-below-xs-down">';
			$h .= \main\DesignUi::getDeckHead($icon, 'commercialisation', $title, $text, 'chevron-right', $aside);
		$h .= '</a>';

		return $h;

	}

	private static function getBadge(string $tint, string $label): string {
		return '<span class="badge badge-'.$tint.' badge-dot">'.$label.'</span>';
	}

	/**
	 * Le matin où l'archive sera prête, celui qui finit la nuit de préparation : ce matin pour une demande faite
	 * avant la fin du service du runner, demain matin sinon (`RequestLib::getNight()`).
	 */
	private static function getPreparing(Request $eRequest): string {

		if($eRequest['night']['to'] === \Clock::date()) {
			$h = s("Votre archive sera prête ce matin.");
		} else {
			$h = s("Votre archive sera prête demain matin.");
		}

		return $h.' '.s("Nous vous enverrons un e-mail.");

	}

	public function getArchiveName(\structure\Structure $eStructure, Request $eRequest): string {
		return 'structure-'.$eStructure['id'].'-'.substr($eRequest['readyAt'], 0, 10).'.tar.gz';
	}

	public static function urlUnlock(Request $eRequest): string {
		return '/portability/request:unlock?id='.$eRequest['id'];
	}

	public static function getReadyMail(\structure\Structure $eStructure, Request $eRequest): array {

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("L'archive de {value} que vous avez demandée le {date} est prête.", ['value' => encode($eStructure['name']), 'date' => \util\DateUi::numeric($eRequest['createdAt'], \util\DateUi::DATE)]).'</p>';

		return \main\MailSoftwareUi::format(
			s("L'archive de {value} est prête", $eStructure['name']),
			$content,
			facts: [
				s("Taille") => \util\TextUi::size($eRequest['size']),
				s("Téléchargeable jusqu'au") => \util\DateUi::numeric($eRequest['expiresAt'], \util\DateUi::DATE),
			],
			buttonLabel: s("Voir l'archive"),
			buttonUrl: \Lime::getUrl().\structure\StructureUi::urlDataExport($eStructure).'#archive'
		);

	}

	/**
	 * Le fichier texte de l'archive, en texte brut : aucun nom n'y est encodé pour une page. Les commandes visent
	 * l'installation que pose docker/install.sh, quelle que soit celle qui écrit l'archive : le conteneur et la base
	 * commune de docker/compose.yml, et la base de structure de son environnement, la dev.
	 */
	public static function getReadme(\structure\Structure $eStructure, array $head, string $preparedAt): string {

		$databaseStructure = \structure\StructureSetting::getDatabaseName($eStructure, environment: ENV_DEV);

		$lines = [
			s("Archive de la structure {value}", $eStructure['name']),
			s("Ouvretaferme a préparé cette archive le {date}. Elle suit la version {version} du format d'export de Ouvretaferme.", ['date' => \util\DateUi::numeric($preparedAt), 'version' => $head['version']]),
			'',
			s("commune.sql contient vos données de la base que Ouvretaferme partage entre toutes les structures, dont la fiche de votre structure, vos produits et les comptes de votre équipe. Les comptes y sont sans adresse e-mail ni mot de passe."),
			s("structure.sql contient la base de données propre à votre structure."),
			'',
			s("Chargez-les dans une installation de Ouvretaferme faite par docker/install.sh, dans sa version du {date}. Depuis le dossier où vous avez ouvert l'archive, créez la base de votre structure, puis chargez les deux fichiers :", ['date' => \util\DateUi::numeric($preparedAt, \util\DateUi::DATE)]),
			'docker exec -i mysql-otf mysql -e "CREATE DATABASE '.$databaseStructure.'"',
			'docker exec -i mysql-otf mysql dev_ouvretaferme < commune.sql',
			'docker exec -i mysql-otf mysql '.$databaseStructure.' < structure.sql',
			'',
			s("Chaque fichier crée les tables qui manquent, puis ajoute toutes vos données ou aucune. Si MySQL rend une erreur, il n'écrit aucune ligne de ce fichier : corrigez la cause, puis relancez la même commande. N'ajoutez pas l'option --force : MySQL sauterait alors l'instruction en erreur et toutes ses lignes, puis chargerait le reste du fichier."),
			s("Relancez enfin bash docker/install.sh depuis le dossier de l'installation : il met la base de votre structure au niveau du code."),
			'',
			s("Une installation faite avec OTF_SUFFIX nomme son conteneur mysql-otf suivi de ce suffixe. Sans Docker, lancez les commandes mysql sans docker exec -i mysql-otf, puis php framework/lime.php -e dev data/upgrade depuis le dossier de l'installation."),
			'',
		];

		return implode("\n", $lines);

	}

}
?>
