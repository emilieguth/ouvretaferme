<?php
namespace town;

class TownSetting extends \Settings {

	/* Version du format que rend TownLib::getPayload(), qui dit quand elle monte */
	const int PAYLOAD_VERSION = 5;

	/* Ce que la Synthèse de l'exercice montre du bourg (`TownLib::getEntry()`), l'image et son bouton ou l'annonce d'un
	 * exercice ouvert, et la scène que l'action `scene` sert au clic */
	const string ENTRY_PREVIEW = 'preview';
	const string ENTRY_TEASER = 'teaser';
	const string ENTRY_SCENE = 'scene';

	const string PLACE_CUSTOMERS = 'customers';
	const string PLACE_SUPPLIERS = 'suppliers';
	const string PLACE_STAFF = 'staff';
	const string PLACE_INVESTMENTS = 'investments';
	const string PLACE_STATE = 'state';
	const string PLACE_ASSOCIATES = 'associates';
	const string PLACE_OTHER = 'other';
	const string PLACE_BANK = 'bank';

	/* Le lieu d'un compte, par la racine de son numéro : la plus longue qui le commence l'emporte, et un compte
	 * sans racine va à PLACE_OTHER. La TVA d'une facture voyage avec elle, vers le lieu de ce qu'elle taxe : il ne
	 * reste à l'État que celle qui lui est versée ou qu'il rembourse. La banque ne se bâtit que sur un emprunt : sans
	 * lui, ses frais retournent aux fournisseurs (`TownLib::getPlaces()`). */
	const array PLACES = [
		'70' => self::PLACE_CUSTOMERS,
		'41' => self::PLACE_CUSTOMERS,
		'4457' => self::PLACE_CUSTOMERS,
		'60' => self::PLACE_SUPPLIERS,
		'61' => self::PLACE_SUPPLIERS,
		'62' => self::PLACE_SUPPLIERS,
		'65' => self::PLACE_SUPPLIERS,
		'66' => self::PLACE_BANK,
		// Les escomptes obtenus réduisent ce qui est réglé aux fournisseurs
		'765' => self::PLACE_SUPPLIERS,
		'67' => self::PLACE_SUPPLIERS,
		'40' => self::PLACE_SUPPLIERS,
		'44566' => self::PLACE_SUPPLIERS,
		'64' => self::PLACE_STAFF,
		'42' => self::PLACE_STAFF,
		'43' => self::PLACE_STAFF,
		'2' => self::PLACE_INVESTMENTS,
		// Des parts sociales ou des dépôts ne sont pas un équipement
		'27' => self::PLACE_OTHER,
		'404' => self::PLACE_INVESTMENTS,
		'44562' => self::PLACE_INVESTMENTS,
		'44' => self::PLACE_STATE,
		'63' => self::PLACE_STATE,
		'69' => self::PLACE_STATE,
		'74' => self::PLACE_STATE,
		// Une subvention d'investissement se reçoit de l'État comme celle d'exploitation
		'13' => self::PLACE_STATE,
		// Le capital, ses primes et le compte de l'exploitant d'une entreprise individuelle : ce que les associés
		// apportent ou reprennent. La racine couvre tout le 10, les réserves et la réévaluation ne passant jamais par
		// la trésorerie
		'10' => self::PLACE_ASSOCIATES,
		'455' => self::PLACE_ASSOCIATES,
		'16' => self::PLACE_BANK,
	];

	/* Les racines dont un compte peut dire une personne : un salaire, une avance, le compte courant d'un associé, un
	 * prélèvement de l'exploitant, le capital d'un associé ou ce qu'il en doit encore, une opération d'un associé sur le
	 * capital, ses dividendes, une créance ou une dette envers un particulier, et le compte propre d'un client ou d'un
	 * fournisseur, dont le numéro peut porter jusqu'à cinq lettres de son nom (`ThirdParty::properties()`), ou que la
	 * comptabilité reprise d'un cabinet tient par tiers sous une facture à recevoir ou à établir, une avance ou une créance
	 * douteuse. Leurs comptes se rangent sous la racine, jamais au numéro, parce que la page se montre à plusieurs et qu'un
	 * compte ouvert au nom d'une personne en donnerait les montants mois par mois (`TownLib::getPlaces()`) */
	const array PERSONAL = ['64', '421', '425', '455', '456', '457', '467', '101', '108', '109', ...\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES, '408', '409', '416', '418', '419'];

	/* Les racines dont la scène lit le solde (`TownLib::getBalances()`), ce que les lieux ne voient pas : l'à-nouveau et
	 * ce qui s'écrit sans passer par la trésorerie */
	const array BALANCES = ['13', '16', '28', '3', '101', '421', '455', '68', '747'];

	/* Les racines d'une immobilisation que le tracteur rapporte du dépôt (`TownLib::getAssets()`) : le matériel et
	 * l'outillage, et les autres immobilisations corporelles, où se rangent le matériel de transport et le mobilier. Un
	 * terrain, une construction ou un bien incorporel ne se charge pas sur une remorque. Tout bien arrive en caisse et reste
	 * rangé au hangar, une chambre froide ou un quad comme les autres : ce qu'il est se lit dans la fiche du lieu */
	const array EQUIPMENT = ['215', '218'];

	const string FAMILY_PLANTS = 'plants';
	const string FAMILY_LIVESTOCK = 'livestock';
	const string FAMILY_ENERGY = 'energy';
	const string FAMILY_SUPPLIES = 'supplies';
	const string FAMILY_MAINTENANCE = 'maintenance';
	const string FAMILY_GOODS = 'goods';
	const string FAMILY_SERVICES = 'services';
	const string FAMILY_OTHER = 'other';

	/* La famille d'un compte d'achats ou de services, par la racine de son numéro, la plus longue l'emportant comme
	 * pour PLACES. Les racines sont celles que portent les trois plans génériques (agricole, général, associatif).
	 * Le 604 n'y est pas : il ne dit pas la même chose d'un plan à l'autre (`TownLib::getFamily()`). */
	const array FAMILIES = [
		'60112' => self::FAMILY_PLANTS,
		'60114' => self::FAMILY_LIVESTOCK,
		'60115' => self::FAMILY_LIVESTOCK,
		'60116' => self::FAMILY_LIVESTOCK,
		'60117' => self::FAMILY_LIVESTOCK,
		'6061' => self::FAMILY_ENERGY,
		'60221' => self::FAMILY_ENERGY,
		'60222' => self::FAMILY_SUPPLIES,
		'60223' => self::FAMILY_SUPPLIES,
		'60224' => self::FAMILY_SUPPLIES,
		'6063' => self::FAMILY_SUPPLIES,
		'6064' => self::FAMILY_SUPPLIES,
		'6068' => self::FAMILY_SUPPLIES,
		'615' => self::FAMILY_MAINTENANCE,
		'607' => self::FAMILY_GOODS,
		'6026' => self::FAMILY_GOODS,
		'61' => self::FAMILY_SERVICES,
		'62' => self::FAMILY_SERVICES,
		'60' => self::FAMILY_OTHER,
	];

	/* Le nombre de piles de l'étalage, par espèce comme par produit : au-delà, les ventes vont aux « autres » */
	const int SALES_TOP = 10;

	/* Le plus de places de la table des salaires, celui des corps que l'équipe du plan 3D montre à la fois
	 * (`SceneCrew.MAX`) : au-delà, la table dirait une équipe que le plan ne montre jamais entière */
	const int TEAM_MAX = 9;

}
?>
