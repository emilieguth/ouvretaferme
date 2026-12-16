<?php
namespace invoicing;

/**
 * Les notes d'une facture reçue, dont le code sujet vient de l'émetteur.
 *
 * Le code (BT-21) et, pour BAR, son contenu (BT-22) sont normalisés — XP Z12-012 §4.4.3 — mais
 * rien n'oblige un émetteur à s'en tenir à ce que le produit connaît. Un match exhaustif y lève une
 * UnhandledMatchError qui emporte l'écran entier de la facture : c'est arrivé en production le
 * 01/09/2026 sur « BAR », que les deux structures concernées recevaient de leur vétérinaire.
 *
 * Lancement : dev/test package=invoicing file=NoteCode
 */
class NoteCodeTest extends \Test {

	/**
	 * Les douze codes que la norme désigne sont tous traduits.
	 *
	 * Ce sont les trois de BR-FR-05 (PMT, PMD, AAB, obligatoires sur toute facture), les sept de
	 * BR-FR-07 (ACC, AAI, SUR, ABL, CUS, BLU, BAR), TXD (BR-FR-CO-14) et DCL, ajouté par la version
	 * de juillet 2025 pour le mandat de facturation. C'est cette liste qui a manqué au produit,
	 * découverte code après code sur l'écran des utilisateurs.
	 */
	public function testStandardCodesAreTranslated(): void {

		$codes = ['PMT', 'PMD', 'AAB', 'ACC', 'AAI', 'SUR', 'ABL', 'CUS', 'BLU', 'BAR', 'TXD', 'DCL'];

		foreach($codes as $code) {
			$this->assertTrue(
				TranslationUi::notes($code) !== '',
				'le code '.$code.' de la norme est traduit'
			);
		}

	}

	/**
	 * Les codes hors norme déjà rencontrés restent traduits.
	 *
	 * Rien n'oblige un émetteur à s'en tenir à la liste de la norme, et ceux-ci sont arrivés un par
	 * un sur l'écran d'utilisateurs. AAY porte en plus les mentions bio que OTF émet lui-même
	 * (UblBuilder.l.php). ZZZ est le fourre-tout de UNTDID 4451, « sujet défini d'un commun accord
	 * entre les partenaires » : la norme ne le désigne pas, mais il est le repli naturel d'un
	 * émetteur qui écrit une note libre, et il est arrivé le 07/09/2026. BAO, « information relative à
	 * un test », avait été écarté de la liste du 10/09 comme illisible sur une facture : un émetteur
	 * y range pourtant des références techniques, reçues par une structure le 08/09/2026. AIV,
	 * « liquidité », avait été écarté de la même liste : un émetteur l'a pourtant envoyé à une
	 * structure, relevé en production le 14/10/2026. AAT, AEF, AGF, AGW, AIQ, AIY et AUU, écartés
	 * de la même liste, sont arrivés ensemble sur deux factures d'une structure, relevés en
	 * production le 19/10/2026. ABD et ACF, écartés de la même liste, sont arrivés ensemble sur une
	 * facture d'une structure, relevés en production le 06/11/2026.
	 */
	public function testEncounteredCodesAreTranslated(): void {

		$codes = ['AAT', 'AAY', 'ABD', 'ACB', 'ACF', 'ADN', 'AEF', 'AGF', 'AGW', 'AIQ', 'AIV', 'AIY', 'AUU', 'BAO', 'PAI', 'REG', 'ZZZ'];

		foreach($codes as $code) {
			$this->assertTrue(
				TranslationUi::notes($code) !== '',
				'le code '.$code.' déjà rencontré est traduit'
			);
		}

	}

	/**
	 * Tous les sujets de UNTDID 4451 sont traduits.
	 *
	 * BT-21 se prend dans UNTDID 4451, que XP Z12-012 ne restreint pas. La liste du 10/09/2026 n'en
	 * traduisait que ceux qu'une facture semblait pouvoir porter, et les émetteurs ont envoyé les
	 * autres, un par un, sur l'écran des utilisateurs. Les 401 sujets sont donc tous traduits, d'après
	 * la codelist officielle publiée en genericode par KoSIT (untdid.4451_4), et seul un code hors de
	 * cette liste reste à signaler.
	 */
	public function testInvoicingSubjectsAreTranslated(): void {

		$codes = [
			'AAA', 'AAB', 'AAC', 'AAD', 'AAE', 'AAF', 'AAG', 'AAI', 'AAJ', 'AAK',
			'AAL', 'AAM', 'AAN', 'AAO', 'AAP', 'AAQ', 'AAR', 'AAS', 'AAT', 'AAU',
			'AAV', 'AAW', 'AAX', 'AAY', 'AAZ', 'ABA', 'ABB', 'ABC', 'ABD', 'ABE',
			'ABF', 'ABG', 'ABH', 'ABI', 'ABJ', 'ABK', 'ABL', 'ABM', 'ABN', 'ABO',
			'ABP', 'ABQ', 'ABR', 'ABS', 'ABT', 'ABU', 'ABV', 'ABW', 'ABX', 'ABZ',
			'ACA', 'ACB', 'ACC', 'ACD', 'ACE', 'ACF', 'ACG', 'ACH', 'ACI', 'ACJ',
			'ACK', 'ACL', 'ACM', 'ACN', 'ACO', 'ACP', 'ACQ', 'ACR', 'ACS', 'ACT',
			'ACU', 'ACV', 'ACW', 'ACX', 'ACY', 'ACZ', 'ADA', 'ADB', 'ADC', 'ADD',
			'ADE', 'ADF', 'ADG', 'ADH', 'ADI', 'ADJ', 'ADK', 'ADL', 'ADM', 'ADN',
			'ADO', 'ADP', 'ADQ', 'ADR', 'ADS', 'ADT', 'ADU', 'ADV', 'ADW', 'ADX',
			'ADY', 'ADZ', 'AEA', 'AEB', 'AEC', 'AED', 'AEE', 'AEF', 'AEG', 'AEH',
			'AEI', 'AEJ', 'AEK', 'AEL', 'AEM', 'AEN', 'AEO', 'AEP', 'AEQ', 'AER',
			'AES', 'AET', 'AEU', 'AEV', 'AEW', 'AEX', 'AEY', 'AEZ', 'AFA', 'AFB',
			'AFC', 'AFD', 'AFE', 'AFF', 'AFG', 'AFH', 'AFI', 'AFJ', 'AFK', 'AFL',
			'AFM', 'AFN', 'AFO', 'AFP', 'AFQ', 'AFR', 'AFS', 'AFT', 'AFU', 'AFV',
			'AFW', 'AFX', 'AFY', 'AFZ', 'AGA', 'AGB', 'AGC', 'AGD', 'AGE', 'AGF',
			'AGG', 'AGH', 'AGI', 'AGJ', 'AGK', 'AGL', 'AGM', 'AGN', 'AGO', 'AGP',
			'AGQ', 'AGR', 'AGS', 'AGT', 'AGU', 'AGV', 'AGW', 'AGX', 'AGY', 'AGZ',
			'AHA', 'AHB', 'AHC', 'AHD', 'AHE', 'AHF', 'AHG', 'AHH', 'AHI', 'AHJ',
			'AHK', 'AHL', 'AHM', 'AHN', 'AHO', 'AHP', 'AHQ', 'AHR', 'AHS', 'AHT',
			'AHU', 'AHV', 'AHW', 'AHX', 'AHY', 'AHZ', 'AIA', 'AIB', 'AIC', 'AID',
			'AIE', 'AIF', 'AIG', 'AIH', 'AII', 'AIJ', 'AIK', 'AIL', 'AIM', 'AIN',
			'AIO', 'AIP', 'AIQ', 'AIR', 'AIS', 'AIT', 'AIU', 'AIV', 'AIW', 'AIX',
			'AIY', 'AIZ', 'AJA', 'AJB', 'ALC', 'ALD', 'ALE', 'ALF', 'ALG', 'ALH',
			'ALI', 'ALJ', 'ALK', 'ALL', 'ALM', 'ALN', 'ALO', 'ALP', 'ALQ', 'ARR',
			'ARS', 'AUT', 'AUU', 'AUV', 'AUW', 'AUX', 'AUY', 'AUZ', 'AVA', 'AVB',
			'AVC', 'AVD', 'AVE', 'AVF', 'BAG', 'BAH', 'BAI', 'BAJ', 'BAK', 'BAL',
			'BAM', 'BAN', 'BAO', 'BAP', 'BAQ', 'BAR', 'BAS', 'BAT', 'BAU', 'BAV',
			'BAW', 'BAX', 'BAY', 'BAZ', 'BBA', 'BBB', 'BLC', 'BLD', 'BLE', 'BLF',
			'BLG', 'BLH', 'BLI', 'BLJ', 'BLK', 'BLL', 'BLM', 'BLN', 'BLO', 'BLP',
			'BLQ', 'BLR', 'BLS', 'BLT', 'BLU', 'BLV', 'BLW', 'BLX', 'BLY', 'BLZ',
			'BMA', 'BMB', 'BMC', 'BMD', 'BME', 'BMF', 'BMG', 'BMH', 'CCI', 'CCJ',
			'CCK', 'CCL', 'CCM', 'CCN', 'CCO', 'CEX', 'CHG', 'CIP', 'CLP', 'CLR',
			'COI', 'CUR', 'CUS', 'DAR', 'DCL', 'DEL', 'DIN', 'DOC', 'DUT', 'EUR',
			'FBC', 'GBL', 'GEN', 'GS7', 'HAN', 'HAZ', 'ICN', 'IIN', 'IMI', 'IND',
			'INS', 'INV', 'IRP', 'ITR', 'ITS', 'LAN', 'LIN', 'LOI', 'MCO', 'MDH',
			'MKS', 'ORI', 'OSI', 'PAC', 'PAI', 'PAY', 'PKG', 'PKT', 'PMD', 'PMT',
			'PRD', 'PRF', 'PRI', 'PUR', 'QIN', 'QQD', 'QUT', 'RAH', 'REG', 'RET',
			'REV', 'RQR', 'SAF', 'SIC', 'SIN', 'SLR', 'SPA', 'SPG', 'SPH', 'SPP',
			'SPT', 'SRN', 'SSR', 'SUR', 'TCA', 'TDT', 'TRA', 'TRR', 'TXD', 'WHI',
			'ZZZ'
		];

		foreach($codes as $code) {
			$this->assertTrue(
				TranslationUi::notes($code) !== '',
				'le sujet '.$code.' de UNTDID 4451 est traduit'
			);
		}

	}

	/**
	 * Aucun code n'est traduit deux fois.
	 *
	 * Un match PHP qui porte deux fois la même clé ne lève rien : le second libellé est perdu, et
	 * la relecture ne voit qu'une liste plus longue. Le contrôle lit le source, faute de pouvoir
	 * interroger un match.
	 */
	public function testNoCodeIsDeclaredTwice(): void {

		$source = file_get_contents(\Package::getPath('invoicing').'/ui/Translation.u.php');

		preg_match_all("/^\t{3}'([A-Z0-9]{3})' =>/m", $source, $matches);

		$codes = $matches[1];
		$duplicates = array_keys(array_filter(array_count_values($codes), fn($count) => $count > 1));

		$this->assertTrue($codes !== [], 'le source a bien été lu');
		$this->assertEquals([], $duplicates, 'code déclaré deux fois : '.implode(', ', $duplicates));

	}

	/**
	 * Un code hors liste ne fait pas tomber l'écran, mais il se signale.
	 *
	 * Les deux moitiés comptent autant l'une que l'autre : sans le repli l'écran tombe, sans le
	 * signalement un code manquant ne se découvre qu'en tombant sur celui d'un utilisateur.
	 */
	public function testUnknownCodeHasNoLabelButIsReported(): void {

		$reported = [];

		set_error_handler(function($code, $message) use (&$reported) {
			$reported[] = $message;
			return TRUE;
		});

		// Un code de plus de trois caractères ne peut être aucun code de UNTDID 4451 : le jour où
		// celui du test finit par être traduit, c'est le test qui ment, pas le produit.
		try {

			$this->assertEquals('', TranslationUi::notes('CODEINCONNU'));
			$this->assertEquals('', TranslationUi::notes(''));

			// Deux fois le même code : le second passage ne doit rien remonter, sinon un code
			// répandu noierait la table des erreurs.
			$this->assertEquals('', TranslationUi::notes('CODEINCONNU'));

		} finally {
			restore_error_handler();
		}

		$this->assertEquals(2, count($reported), 'un signalement par code inconnu, pas par appel');
		$this->assertTrue(str_contains($reported[0], 'CODEINCONNU'), 'le code inconnu est nommé : '.$reported[0]);

	}

	/** Un code connu ne remonte rien. */
	public function testKnownCodeIsNotReported(): void {

		$reported = 0;

		set_error_handler(function() use (&$reported) {
			$reported++;
			return TRUE;
		});

		try {
			TranslationUi::notes('AAB');
			TranslationUi::notes('BAR');
		} finally {
			restore_error_handler();
		}

		$this->assertEquals(0, $reported, 'un code traduit ne remonte aucune erreur');

	}

	/** Les cinq valeurs que la norme autorise derrière BAR se lisent en clair. */
	public function testProcessingValuesAreTranslated(): void {

		$values = ['B2B', 'B2BINT', 'B2C', 'OUTOFSCOPE', 'ARCHIVEONLY'];

		foreach($values as $value) {
			$this->assertTrue(
				TranslationUi::noteProcessing($value) !== $value,
				'la valeur '.$value.' est traduite'
			);
		}

	}

	/**
	 * Une valeur inattendue s'affiche telle quelle.
	 *
	 * Contrairement au code sujet, elle est le contenu même de la note : la taire perdrait
	 * l'information que l'émetteur a voulu transmettre.
	 */
	public function testUnknownProcessingValueStaysVisible(): void {

		$this->assertEquals('B2X', TranslationUi::noteProcessing('B2X'));

	}

}
?>
