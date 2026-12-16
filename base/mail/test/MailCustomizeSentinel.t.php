<?php
namespace mail;

/**
 * L'inventaire des e-mails personnalisables : ce que les packages déclarent, ce que la base porte et
 * ce que les écrans affichent doivent se correspondre.
 *
 * `mailCustomize.type` n'est plus un enum : la base ne refuse plus une valeur qu'aucun code ne lit, et
 * rien ne rappellera à qui ajoutera un e-mail dans un package que son libellé, ses variables et son
 * contenu par défaut doivent citer les mêmes noms. Trois comparaisons, chacune dans les deux sens quand
 * elle en a deux :
 *
 * 1. les clés du registre (`CustomizeTypeLib`) contre la liste déclarée ici, `TYPES` ;
 * 2. les valeurs stockées dans `mailCustomize.type` contre la vente (`Customize::TYPES_SELLING`) et le
 *    registre : une valeur orpheline est une personnalisation qu'aucun écran ne montre plus ;
 * 3. pour chaque type déclaré, les libellés de la classe de présentation contre les variables et blocs
 *    déclarés, et chaque `@nom` des contenus par défaut contre ces mêmes noms.
 *
 * Lecture seule. Les comportements sont dans `Customize.t.php`.
 *
 * Lancement : dev/test package=mail file=MailCustomizeSentinel
 */
class MailCustomizeSentinelTest extends \Test {

	/**
	 * Les e-mails que les packages déclarent, et pourquoi.
	 */
	const TYPES = [
		// L'e-mail du lien de la visio d'une formation, sous son bouton (chantier groupe, lot G18d). Le haut reste au code, qui rend l'e-mail par la clé `mail`
		'learning-date-linked' => 'learning',
		// L'annonce d'une formation aux membres d'un réseau ou aux promotions d'un groupe (chantier groupe, lot G131). Le titre et le texte au groupe, le héros, les faits et le bouton au code, qui rend l'e-mail par la clé `mail`
		'learning-course-announce' => 'learning',
		// Les e-mails qu'un geste de l'équipe fait partir aux inscrits d'une date : quiz ouvert, attestation de présence, date annulée, formation supprimée, place annulée, personne ajoutée (chantier groupe, lot G131-2). Le titre et un texte au réseau, le reste au code, qui rend l'e-mail par la clé `mail`
		'learning-date-quiz' => 'learning',
		'learning-date-attestation' => 'learning',
		'learning-date-canceled' => 'learning',
		'learning-course-deleted' => 'learning',
		'learning-date-canceled-community' => 'learning',
		'learning-date-added' => 'learning',
		// L'inscription que l'équipe déplace vers une autre date de la même formation (chantier groupe, lot G127), même partage
		'learning-date-moved' => 'learning',
		// Le questionnaire de satisfaction d'une date (chantier formations-compta, questionnaire de satisfaction), même partage
		'learning-date-survey' => 'learning',
		// Le certificat VIVEA et le replay d'une date que VIVEA finance (chantier groupe, lot G194), même partage ; le titre du réseau ne vaut que pour l'e-mail avec le certificat
		'learning-date-closing' => 'learning',
		// La demande d'inscription à une formation en ligne annulée par l'équipe (chantier groupe, lot G131-2), même partage
		'learning-enrollment-canceled-community' => 'learning',
		// La relance avant la fin d'une adhésion, envoyée par le cron amap/membership (lot D5 du chantier AMAP)
		'amap-membership-renew' => 'amap',
		// Les quatre e-mails de la page Rappels aux adhérents, envoyés par les crons de amap/page/cron (lot rappels-personnalisation du chantier amap-oeil-neuf)
		'amap-remind-distribution' => 'amap',
		'amap-remind-payment' => 'amap',
		'amap-remind-unpaid' => 'amap',
		'amap-remind-duty' => 'amap',
		// L'annonce hebdomadaire des livraisons d'une boutique, envoyée par le cron shop/delivery:open (lot 12 du chantier commercialisation), personnalisée boutique par boutique
		'shop-open' => 'shop',
		// Les cinq e-mails des relevés de prix d'un réseau, demande, relance, invitation, relevé et confirmation de réponse (lot L3-mails du chantier mercuriale/ajustements). Le bouton et la phrase propre à chaque ferme restent au code, qui rend l'e-mail par la clé `mail`
		'quotation-request' => 'quotation',
		'quotation-reminder' => 'quotation',
		'quotation-invitation' => 'quotation',
		'quotation-report' => 'quotation',
		'quotation-response' => 'quotation',
	];

	/** La migration qui a ouvert la colonne, à jouer sur une base où une valeur paraît orpheline */
	const MIGRATION = 'migration/2026-09-19-mail-personnalisation-types.md';

	public function testRegistry(): void {

		$types = CustomizeTypeLib::getTypes();

		$undeclared = array_values(array_diff($types, array_keys(self::TYPES)));
		$this->assertEquals([], $undeclared, 'e-mail du registre absent de MailCustomizeSentinelTest::TYPES, à y déclarer avec sa raison : '.implode(', ', $undeclared));

		$missing = array_values(array_diff(array_keys(self::TYPES), $types));
		$this->assertEquals([], $missing, 'e-mail déclaré dans MailCustomizeSentinelTest::TYPES qu\'aucun package ne déclare plus : '.implode(', ', $missing));

	}

	public function testStoredTypes(): void {

		$stored = Customize::model()
			->select(['type'])
			->group('type')
			->getCollection()
			->getColumn('type');

		$orphans = array_values(array_diff($stored, Customize::TYPES_SELLING, CustomizeTypeLib::getTypes()));

		$this->assertEquals([], $orphans, 'valeur de mailCustomize.type qu\'aucun code ne lit : '.implode(', ', $orphans).'. Si la base n\'a pas joué '.self::MIGRATION.', la jouer ; sinon, le package qui déclarait cet e-mail l\'a retiré sans reprendre ses lignes');

	}

	public function testDeclaredNames(): void {

		foreach(CustomizeTypeLib::getTypes() as $type) {

			$declaration = CustomizeTypeLib::get($type);
			$ui = $declaration['ui'];
			$names = array_merge($declaration['variables'], $declaration['blocks']);

			$labels = array_keys($ui::getCustomizeVariables($type));

			$unlabelled = array_values(array_diff($names, $labels));
			$this->assertEquals([], $unlabelled, $type.' : variable déclarée sans libellé dans '.$ui.'::getCustomizeVariables() : '.implode(', ', $unlabelled));

			$undeclared = array_values(array_diff($labels, $names));
			$this->assertEquals([], $undeclared, $type.' : libellé de '.$ui.'::getCustomizeVariables() sans variable déclarée : '.implode(', ', $undeclared));

			[$subject, $template] = $ui::getCustomizeDefault($type);

			preg_match_all('/@([a-zA-Z]+)/', $subject.' '.$template, $matches);

			$unknown = array_values(array_unique(array_diff($matches[1], $names)));
			$this->assertEquals([], $unknown, $type.' : @nom du contenu par défaut qu\'aucune variable ne remplace : '.implode(', ', $unknown));

		}

	}

}
?>
