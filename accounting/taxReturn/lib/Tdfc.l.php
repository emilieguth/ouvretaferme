<?php
namespace taxReturn;

/**
 * Ce que la DGFiP attend d'une liasse fiscale, quel que soit le canal du dépôt : la catégorie, le régime et la ROF de
 * chaque formulaire, la désignation d'une personne morale, le titre et la qualité d'un associé, et la longueur des zones
 * d'adresse. La saisie des associés le lit pour refuser ce qui ne partirait pas. Rien n'y lit la base ni l'horloge.
 *
 * Cahier des charges EDI-TDFC 2026, vol. III A et vol. IV, tables tdfc26d et tdfc26f du kit d'autotest.
 */
class TdfcLib {

	/* Une adresse sans numéro de voie porte 0000 (vol. IV TDFC, l. 3165), suivi de l'indice de répétition B, T ou Q, ou d'un
	 * blanc, puis du type et du nom de la voie sur trente caractères (l. 3161) */
	const int STREET_NUMBER_LENGTH = 4;
	const int STREET_NAME_LENGTH = 30;

	/* Le code postal tient en dix-sept caractères (3251, an..17, vol. III A TDFC, l. 650), et en cinq chiffres en France */
	const int POSTCODE_LENGTH = 17;
	const string POSTCODE_FRANCE = '/^[0-9]{5}$/';

	/**
	 * La catégorie (TCF), le régime (TRF) et l'imposition (TBS) que chaque liasse déclare, et le préfixe de sa ROF. Le
	 * couple catégorie-régime suit tdfc26f (`2139 … BABS`, `2143 … BABN`, `2033A … BIRS`, `2050 … BIRN`). La donnée BC ne
	 * part qu'avec la catégorie BI, et y est alors obligatoire (contrôle 011, vol. IV TDFC, l. 7670-7671).
	 */
	const array FORMS = [
		TaxReturnLib::FORM_2139 => ['category' => 'BA', 'regime' => 'BS', 'tax' => NULL, 'rof' => 'BA'],
		TaxReturnLib::FORM_2143 => ['category' => 'BA', 'regime' => 'BN', 'tax' => NULL, 'rof' => 'BA'],
		TaxReturnLib::FORM_2065_2033 => ['category' => 'BI', 'regime' => 'RS', 'tax' => 'IS', 'rof' => 'IS'],
		TaxReturnLib::FORM_2065_2050 => ['category' => 'BI', 'regime' => 'RN', 'tax' => 'IS', 'rof' => 'IS'],
	];

	/**
	 * Le préfixe de la ROF d'une liasse, BA ou IS (R-104), que l'envoi complète par le rang de l'obligation.
	 */
	public static function getRofPrefix(string $form): string {

		return self::FORMS[$form]['rof'] ?? throw new \Exception('Form '.$form.' is not sent in EDI-TDFC');

	}

	/**
	 * La désignation d'une personne morale sur les trois composants d'un NAD : la raison sociale sur deux, puis la forme
	 * juridique. NULL quand la raison sociale ne tient pas en deux composants.
	 *
	 * @return string[]|null
	 */
	public static function getLegalNames(string $legalName, ?int $legalCategory): ?array {

		$names = \company\DgfipLib::split(self::clean($legalName), \company\DgfipLib::NAME_LENGTH);

		if($names === [] or count($names) > 2) {
			return NULL;
		}

		return [$names[0], $names[1] ?? '', \company\DgfipLib::getLegalForm($legalCategory) ?? ''];

	}

	/**
	 * Le titre d'un associé sur quatre caractères au plus, M ou MME, comme le cahier l'écrit (3036, vol. III A TDFC,
	 * l. 675 et 735-746) : c'est une donnée remise à la DGFiP, et non un libellé de l'écran, qui suivrait la langue de
	 * l'utilisateur.
	 */
	public static function getTitle(?string $title): string {

		return match($title) {
			Associate::MRS => 'MME',
			Associate::MR => 'M',
			NULL => '',
		};

	}

	/**
	 * La qualité d'un associé au cadre H de la 2065 bis, donnée remise à la DGFiP comme le titre (getTitle()).
	 */
	public static function getQuality(string $quality): string {

		return match($quality) {
			Associate::MANAGER => 'Gérant',
			Associate::PARTNER => 'Associé',
		};

	}

	/**
	 * Le numéro et le nom d'une voie saisie sur une ligne : un numéro en tête se met à part, sinon la voie entière est son
	 * nom.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function getStreetParts(string $street): array {

		$street = self::clean($street);

		if(preg_match('/^([0-9]{1,'.self::STREET_NUMBER_LENGTH.'}) +(.+)$/', $street, $match) === 1) {
			return [$match[1], $match[2]];
		} else {
			return ['', $street];
		}

	}

	/**
	 * Une valeur saisie qui s'écrit en ISO 8859-15 mais dépasse la longueur de sa zone, mesurée comme l'envoi la mesure. Un
	 * caractère hors du jeu n'est pas une question de longueur : l'envoi le refuse par son propre échec.
	 */
	public static function isTooLong(string $value, int $length): bool {

		$value = self::clean($value);

		return (
			\company\DgfipLib::fits($value, PHP_INT_MAX) and
			\company\DgfipLib::fits($value, $length) === FALSE
		);

	}

	/**
	 * Un caractère de contrôle, C0 ou C1, n'a pas sa place dans une zone EDIFACT, et un saut de ligne venu de l'annuaire ou
	 * de la saisie ferait rejeter le message. Il devient une espace, pour ne pas coller les mots qu'il séparait, avant que
	 * la longueur de la zone ne se mesure.
	 */
	public static function clean(string $value): string {

		return trim(preg_replace(['/\p{Cc}/u', '/ {2,}/'], ' ', $value));

	}

}
?>
