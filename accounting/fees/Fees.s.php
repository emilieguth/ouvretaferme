<?php
namespace fees;

/**
 * La déclaration des honoraires (DAS-2), CGI, art. 240, et BOI-BIC-DECLA-30-70-20-20250212 : les comptes qu'elle lit,
 * la nature que chacun propose et le seuil, en un seul lieu que la clôture et la revue lisent aussi.
 */
class FeesSetting extends \Settings {

	// Plus de 2 400 € par an et par bénéficiaire, toutes natures additionnées (BOI-BIC-DECLA-30-70-20-20250212 § 140) :
	// une somme égale au seuil ne se déclare pas
	const float THRESHOLD = 2400.0;

	/**
	 * Le préfixe de chaque compte lu, et la nature qu'il propose, que la structure corrige. Une proposition, jamais une
	 * règle : le compte ne dit pas toujours la nature de la somme.
	 *
	 * - 6226 et 6225 en H : les honoraires des professions libérales, vétérinaires compris (§ 280). Le 6225 n'est
	 *   « Honoraires vétérinaires » qu'au plan agricole, les deux autres plans y rangeant l'affacturage
	 *   (`AGRICULTURAL_ONLY`).
	 * - 6185 en H : la formation professionnelle payée à un organisme formateur (§ 280), AR restant au choix.
	 * - 6221 et 6222 en C : les rémunérations des intermédiaires (§ 180 et 190), CO au choix, aucun texte ne reliant
	 *   le compte à l'une plutôt qu'à l'autre. Les commissions d'un prestataire de paiement que le cahier de caisse
	 *   passe au 6222 se montrent à part (`BeneficiaryLib::getByYear()`).
	 * - 6228 en AR, 6516 en DA, 6511 et 6518 en DI.
	 * - 653 sans nature proposée : les jetons de présence ne se proposent jamais d'office, la structure choisit.
	 *
	 * Les clés sont celles de `PREFIXES`, dans le même ordre : une expression constante ne peut pas appeler
	 * `array_keys()`. La nature proposée est la clé du groupe calculé (`Amount.computedGroup`), `Amount::UNPROPOSED` pour
	 * le 653, et la revue lit la liste (`Beneficiary.t.php` exige l'égalité).
	 */
	const array ACCOUNTS = [
		'6226' => Amount::H,
		'6225' => Amount::H,
		'6185' => Amount::H,
		'6221' => Amount::C,
		'6222' => Amount::C,
		'6228' => Amount::AR,
		'6516' => Amount::DA,
		'6511' => Amount::DI,
		'6518' => Amount::DI,
		'653' => NULL,
	];

	const array PREFIXES = ['6226', '6225', '6185', '6221', '6222', '6228', '6516', '6511', '6518', '653'];

	// Les préfixes lus au plan agricole seulement : le plan comptable général et celui des associations intitulent le
	// 6225 « Rémunérations d'affacturage » (table companyGenericAccount)
	const array AGRICULTURAL_ONLY = ['6225'];

	/**
	 * Les frais d'actes et de contentieux (6227), montrés à part, hors du total, au choix de la structure, avec la nature
	 * H proposée : ils peuvent porter les honoraires d'un avocat ou d'un expert, qui se déclarent, ceux d'un notaire
	 * ou d'un huissier au tarif réglementaire, que la structure peut omettre, et des droits qui ne rémunèrent personne
	 * (BOI-BIC-DECLA-30-70-20-20250212 § 280).
	 */
	const array DEEDS_ACCOUNTS = ['6227' => Amount::H];

	/** Les préfixes que le plan de l'exercice porte comme honoraires (`AGRICULTURAL_ONLY`). */
	public static function getPrefixes(\financialYear\FinancialYear $eFinancialYear): array {

		return array_values(array_filter(
			self::PREFIXES,
			fn(string $prefix) => ($eFinancialYear->isAgriculturalPlan() or in_array($prefix, self::AGRICULTURAL_ONLY, TRUE) === FALSE)
		));

	}

	/**
	 * Les préfixes de tous les comptes que le relevé lit, frais d'actes compris, que le point de clôture et la revue
	 * lisent aussi : une question ne dit pas qu'un compte est vide sans avoir lu ceux que le point compte.
	 */
	public static function getPrefixesWithDeeds(\financialYear\FinancialYear $eFinancialYear): array {

		return [...self::getPrefixes($eFinancialYear), ...array_map(strval(...), array_keys(self::DEEDS_ACCOUNTS))];

	}

	/**
	 * La TVA payée au bénéficiaire, qui fait le montant TTC (§ 160, sommes mises à sa disposition) : la TVA déductible
	 * facturée (44566), et la même TVA en attente de son paiement en comptabilité d'engagement (44589), reportée au
	 * 44566 par une écriture du règlement qui ne cite pas la charge. La TVA autoliquidée (445662) est due au Trésor par
	 * la structure, le bénéficiaire ne la reçoit pas. La TVA non déductible est déjà dans la charge.
	 */
	const array VAT_PAID_ACCOUNTS = ['44566', '44589'];
	const string VAT_SELF_ASSESSED_ACCOUNT = '445662';

	// Les appels à l'annuaire qu'un rattrapage fait au plus, la requête web attendant leur réponse
	const int DIRECTORY_CALLS = 20;

	// Le temps pendant lequel un rattrapage écarte une fiche que l'annuaire n'a pas su compléter, en secondes
	const int DIRECTORY_RETRY = 86400;

	// La version de la photo du dépôt (`History.snapshot`), à monter quand sa forme change
	const int SNAPSHOT_VERSION = 1;

}
?>
