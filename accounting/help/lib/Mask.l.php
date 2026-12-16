<?php
namespace help;

/**
 * Ce qui ne part chez aucun modèle (décidé le 2026-11-14, sur avis juridique) : un IBAN, quel qu'en soit
 * le titulaire, une adresse électronique, un numéro de téléphone, et ce qui désigne la structure, son
 * nom, son adresse, son SIREN, ses comptes bancaires, ses membres et ses associés. Chaque valeur trouvée cède la place à un marqueur
 * numéroté (`[PERSONNE_1]`, `[IBAN_1]`…) que le modèle recopie dans sa réponse, et `unmask()` y remet la
 * valeur d'origine : un lecteur reçoit la réponse qu'il aurait reçue sans le masquage, et compare toujours
 * l'acheteur lu au nom de la structure ou l'IBAN lu à ses comptes.
 *
 * La règle va dans un seul sens : au moindre doute, une valeur se masque. Un marqueur posé à tort ne coûte
 * qu'un peu de lecture au modèle, puisqu'il est rendu ensuite ; une valeur oubliée part pour de bon.
 * D'où la correspondance large des noms (casse, accents et séparateurs ignorés, une lettre près sur les
 * mots longs, forme collée dans une adresse web), mesurée sur les justificatifs de la dev le
 * 2026-11-14 (`lot-masquage-ia/mesure.md`).
 */
class MaskLib {

	const STRUCTURE = 'STRUCTURE';
	const ADDRESS = 'ADRESSE';
	const PERSON = 'PERSONNE';
	const EMAIL = 'EMAIL';
	const PHONE = 'TELEPHONE';
	const SIREN = 'SIREN';
	const IBAN = 'IBAN';
	const ACCOUNT = 'COMPTE';

	/** Ajoutée à la consigne d'un appel dont le contenu porte un marqueur. */
	const INSTRUCTION = 'Certaines valeurs du document sont remplacées par des marqueurs entre crochets, comme [PERSONNE_1], [STRUCTURE_1] ou [IBAN_1] : quand tu relèves une de ces valeurs, recopie son marqueur tel quel, sans le compléter ni le traduire.';

	/**
	 * La longueur de l'IBAN des pays de l'espace SEPA (registre IBAN de SWIFT). Elle permet de couper un
	 * IBAN suivi d'autre chose sans perdre la fin du texte. Un autre pays se reconnaît à sa clé, sur la plus
	 * longue suite qui la vérifie entre `IBAN_FOREIGN_MIN` et `IBAN_FOREIGN_MAX` caractères.
	 */
	const IBAN_LENGTHS = [
		'AD' => 24, 'AT' => 20, 'BE' => 16, 'BG' => 22, 'CH' => 21, 'CY' => 28, 'CZ' => 24, 'DE' => 22,
		'DK' => 18, 'EE' => 20, 'ES' => 24, 'FI' => 18, 'FR' => 27, 'GB' => 22, 'GI' => 23, 'GR' => 27,
		'HR' => 21, 'HU' => 28, 'IE' => 22, 'IS' => 26, 'IT' => 27, 'LI' => 21, 'LT' => 20, 'LU' => 20,
		'LV' => 21, 'MC' => 27, 'MT' => 31, 'NL' => 18, 'NO' => 15, 'PL' => 28, 'PT' => 25, 'RO' => 24,
		'SE' => 24, 'SI' => 19, 'SK' => 24, 'SM' => 27, 'VA' => 22,
	];

	/**
	 * Le nombre de caractères avant un début d'IBAN où « IBAN », « RIB » ou « BIC » l'annoncent : un IBAN
	 * annoncé se masque même à clé fausse ou coupé, mal lu par l'OCR, alors qu'une suite de lettres et de
	 * chiffres qui en a seulement la forme (un numéro de TVA suivi d'une référence) reste.
	 */
	const IBAN_ANNOUNCE = 40;

	/** La longueur sous laquelle un IBAN annoncé n'en est plus un : le code pays, la clé et dix caractères. */
	const IBAN_ANNOUNCED_MIN = 14;

	/** Les bornes de longueur d'un IBAN hors de l'espace SEPA (ISO 13616). */
	const IBAN_FOREIGN_MIN = 15;
	const IBAN_FOREIGN_MAX = 34;

	/** Les séparateurs de suite qu'un IBAN supporte : la cellule d'un tableau que l'OCR rend en Markdown (` | `) en compte trois. */
	const IBAN_SEPARATORS_MAX = 3;

	/**
	 * Ce qui annonce un numéro de téléphone écrit sans séparateur ou de séparateurs mêlés, dans les `PHONE_ANNOUNCE` caractères qui
	 * le précèdent : seul, `0639985678` a la forme d'un numéro de facture.
	 */
	const PHONE_ANNOUNCE = 20;
	const PHONE_ANNOUNCE_WORDS = '/(?<!\p{L})(t[ée]l|mobile|port(?:able|\.)|fax|phone|gsm)/iu';

	/** La longueur à partir de laquelle un numéro de compte se cherche sans borne, voir `getCharactersPattern()`. */
	const ACCOUNT_UNBOUNDED = 11;

	/** Un nom plus court se confondrait avec un mot quelconque. */
	const VALUE_MIN = 4;

	/** Les mots de cette longueur et plus se reconnaissent à une lettre près, une faute d'OCR. */
	const FUZZY_MIN = 6;

	/** La forme collée d'un nom (`gaecdumoulin` d'une adresse web) se cherche à partir de cette longueur. */
	const GLUED_MIN = 8;

	/**
	 * Les valeurs de la structure, relues par son id : l'élément reçu ne garantit que lui. Rien n'est gardé
	 * d'un appel à l'autre, un associé retiré ne doit plus se masquer, et un appel au modèle coûte des
	 * secondes là où cette lecture coûte quelques requêtes. Une structure vide (base commune) n'a aucune
	 * valeur : seules les formes (IBAN, RIB) se masquent alors.
	 *
	 * Les tiers des comptes 4551 et les comptes bancaires vivent dans la base de la structure, ouverte par
	 * l'appelant, et ne se lisent que si sa comptabilité existe : une demande d'aide ou un
	 * document de vente se lisent sans elle.
	 *
	 * @return array<string, string[]> les valeurs par sorte de marqueur
	 */
	public static function getValues(\structure\Structure $eStructure): array {

		$values = array_fill_keys([self::STRUCTURE, self::ADDRESS, self::PERSON, self::PHONE, self::SIREN, self::ACCOUNT], []);

		if($eStructure->empty()) {
			return $values;
		}

		$eStructureMasked = \structure\StructureLib::getById($eStructure['id'], ['id', 'name', 'legalName', 'phone', 'siret', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity']);

		$values[self::STRUCTURE] = [(string)$eStructureMasked['name'], (string)$eStructureMasked['legalName']];
		$values[self::ADDRESS] = [
			(string)$eStructureMasked['legalStreet1'],
			(string)$eStructureMasked['legalStreet2'],
			// Le code postal avec la ville : la ville seule peut être celle d'un fournisseur
			$eStructureMasked['legalPostcode'].' '.$eStructureMasked['legalCity'],
		];
		// Son téléphone, en plus de la forme : enregistré à l'étranger ou imprimé sans séparateur ni annonce,
		// la forme ne le voit pas. Une adresse électronique se reconnaît toujours à son `@`.
		$values[self::PHONE] = [(string)$eStructureMasked['phone']];

		$siret = preg_replace('/\D/', '', (string)$eStructureMasked['siret']);

		if(strlen($siret) >= 9) {
			$values[self::SIREN] = [$siret, substr($siret, 0, 9)];
		}

		foreach(\structure\MemberLib::getUsersActiveByStructure($eStructureMasked) as $eUser) {

			$values[self::PERSON][] = $eUser['firstName'].' '.$eUser['lastName'];
			$values[self::PERSON][] = $eUser['lastName'].' '.$eUser['firstName'];
			$values[self::PERSON][] = (string)$eUser['lastName'];

		}

		if($eStructureMasked->conf(\structure\Feature::class)['hasAccounting']) {

			// Tous exercices confondus, et non ceux de `AccountLib::getAssociates()`, qui part de l'exercice
			// courant : un associé d'un exercice clos peut encore figurer sur une pièce
			foreach(\account\AccountLib::getAssociateThirdParties() as $eThirdParty) {

				$name = (string)$eThirdParty['name'];
				$words = preg_split('/\s+/u', trim($name));

				$values[self::PERSON][] = $name;
				$values[self::PERSON][] = implode(' ', array_reverse($words));

			}

			// Tous les comptes, désactivés compris : leur IBAN figure encore sur les pièces anciennes
			$cBankAccount = \bank\BankAccount::model()
				->select(['iban', 'enableBankingIban'])
				->getCollection();

			foreach($cBankAccount as $eBankAccount) {

				foreach([$eBankAccount['iban'], $eBankAccount['enableBankingIban']] as $iban) {

					$iban = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$iban));

					if(strlen($iban) < 15) {
						continue;
					}

					// L'IBAN, le BBAN qu'il porte, et pour la France son numéro de compte seul : une facture
					// imprime souvent le RIB en colonnes, où l'IBAN entier ne se lit pas
					$values[self::ACCOUNT][] = $iban;
					$values[self::ACCOUNT][] = substr($iban, 4);

					if(in_array(substr($iban, 0, 2), ['FR', 'MC'], TRUE) and strlen($iban) === 27) {
						$values[self::ACCOUNT][] = substr($iban, 14, 11);
					}

				}

			}

		}

		foreach($values as $kind => $list) {
			$values[$kind] = array_values(array_unique(array_filter(array_map(trim(...), $list), fn(string $value) => self::isValue($kind, $value))));
		}

		return $values;

	}

	/**
	 * `$text` masqué. `$markers` porte les marqueurs déjà posés, valeur d'origine par marqueur, et
	 * s'enrichit de ceux de ce texte : une même valeur garde son marqueur d'un texte à l'autre d'un appel.
	 *
	 * @param array<string, string[]> $values voir `getValues()`
	 * @param array<string, string> $markers
	 */
	public static function mask(string $text, array $values, array &$markers): string {

		// Avant tout le reste : une adresse porte des noms et des chiffres que les passes suivantes couperaient
		$text = self::replace('/(?<![\w.%+\-])[\w.%+\-]+@[\w\-]+(?:\.[\w\-]+)*\.[A-Za-z]{2,}(?![\w\-])/u', self::EMAIL, $text, $markers);

		$text = self::maskIbans($text, $markers);

		// Le RIB français en quatre blocs : banque, guichet, compte, clé, aussi en cellules d'un tableau
		$text = self::replace('/(?<![0-9A-Za-z])\d{5}[ \t\x{00A0}|]+\d{5}[ \t\x{00A0}|]+[0-9A-Z]{11}[ \t\x{00A0}|]+\d{2}(?![0-9A-Za-z])/u', self::ACCOUNT, $text, $markers);

		// Les plus longs d'abord : le SIRET avant le SIREN, l'IBAN avant le numéro de compte qu'il porte
		$digits = [];

		foreach([self::ACCOUNT, self::SIREN] as $kind) {
			foreach($values[$kind] as $value) {
				$digits[] = [$kind, $value];
			}
		}

		usort($digits, fn(array $a, array $b) => strlen($b[1]) <=> strlen($a[1]));

		foreach($digits as [$kind, $value]) {
			$text = self::replace(self::getCharactersPattern($value, $kind), $kind, $text, $markers);
		}

		// Après les SIREN et les comptes de la structure, déjà marqués ; ceux des autres, la forme les écarte
		$text = self::maskPhones($text, $markers);

		foreach($values[self::PHONE] as $value) {
			$text = self::replace(self::getPhonePattern($value), self::PHONE, $text, $markers);
		}

		return self::maskWords($text, $values, $markers);

	}

	/**
	 * La réponse du modèle, chaque marqueur rendu à sa valeur. Une chaîne qui porte un marqueur que
	 * l'appel n'a pas posé devient `NULL` : le modèle l'a inventé ou abîmé, et la valeur ne se devine pas.
	 *
	 * @param array<string, string> $markers
	 */
	public static function unmask(mixed $value, array $markers): mixed {

		if(is_array($value)) {
			return array_map(fn(mixed $item) => self::unmask($item, $markers), $value);
		}

		if(is_string($value) === FALSE) {
			return $value;
		}

		$unknown = FALSE;

		$unmasked = preg_replace_callback('/'.self::getMarkerPattern().'/i', function(array $match) use($markers, &$unknown) {

			$marker = strtoupper($match[0]);

			if(array_key_exists($marker, $markers) === FALSE) {
				$unknown = TRUE;
				return $match[0];
			}

			return $markers[$marker];

		}, $value);

		return $unknown ? NULL : $unmasked;

	}

	private static function isValue(string $kind, string $value): bool {

		return match($kind) {
			self::SIREN, self::ACCOUNT => strlen($value) >= 9,
			self::PHONE => strlen(preg_replace('/\D/', '', $value)) >= 6,
			self::STRUCTURE, self::ADDRESS, self::PERSON => strlen(str_replace(' ', '', self::normalize($value))) >= self::VALUE_MIN,
		};

	}

	/**
	 * Vrai quand `$text` porte un IBAN que `mask()` remplacerait par un marqueur.
	 */
	public static function hasIban(string $text): bool {

		$markers = [];
		self::maskIbans($text, $markers);

		return $markers !== [];

	}

	/**
	 * Chaque IBAN du texte : un code pays et deux chiffres, en capitales, ou en minuscules collés (`fr76`,
	 * qu'une phrase n'écrit pas comme `de 12`), au début d'un mot ou collés à « IBAN », « RIB » ou « BIC ».
	 * Suivent des lettres et des chiffres séparés au plus par `IBAN_SEPARATORS_MAX` blancs, tirets, points,
	 * barres ou barres obliques, sauts de ligne compris (un IBAN coupé en fin de ligne, ou rendu en cellules
	 * de tableau). Seuls les caractères de l'IBAN se masquent : ce qui le suit reste. Chaque début se lit
	 * pour lui-même, un candidat refusé ne cachant pas un IBAN qui commence dedans (un numéro de TVA suivi
	 * de l'IBAN).
	 *
	 * @param array<string, string> $markers
	 */
	private static function maskIbans(string $text, array &$markers): string {

		preg_match_all('/(?:(?<![A-Za-z0-9])|(?<=[Ii][Bb][Aa][Nn])|(?<=[Rr][Ii][Bb])|(?<=[Bb][Ii][Cc]))(?:([A-Z]{2})[ \x{00A0}]?\d{2}|([a-z]{2})\d{2})/u', $text, $starts, PREG_OFFSET_CAPTURE | PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

		$spans = [];
		$end = -1;

		foreach($starts as $start) {

			$offset = $start[0][1];

			if($offset < $end) {
				continue;
			}

			$country = strtoupper($start[1][0] ?? $start[2][0]);
			$isAnnounced = (preg_match('/\b(iban|rib|bic)\b/i', substr($text, max(0, $offset - self::IBAN_ANNOUNCE), min(self::IBAN_ANNOUNCE, $offset))) === 1);

			if(array_key_exists($country, self::IBAN_LENGTHS)) {

				$length = self::IBAN_LENGTHS[$country];
				[$compact, $ends] = self::readCompact($text, $offset, $length);

				// Une suite de la longueur du pays se masque même à clé fausse, le plus souvent une faute de
				// lecture de l'OCR sur un vrai IBAN, quand elle s'écrit comme un IBAN, collée ou en blocs de
				// quatre : lue à travers d'autres séparateurs, elle coud un numéro de TVA, une date et un
				// numéro de facture. Un IBAN à clé juste qui commence dedans la laisse aussi : elle n'est alors
				// que le numéro de TVA qui le précède, lu avec son début
				$isIban = (
					(strlen($compact) === $length and (
						self::isIbanValid($compact) or
						(self::isIbanWritten(substr($text, $offset, $ends[count($ends) - 1] - $offset)) and self::hasIbanWithin($text, $starts, $offset, $ends[count($ends) - 1]) === FALSE)
					)) or
					($isAnnounced and strlen($compact) >= self::IBAN_ANNOUNCED_MIN)
				);

			} else {

				// Hors de l'espace SEPA, la longueur ne se connaît pas : toute la suite quand l'IBAN est annoncé,
				// sinon la plus longue suite à clé juste, et seulement collée au pays (`AL47`), une vingtaine de
				// longueurs essayées sur une ligne en capitales (`HT 20 100`) en trouvant souvent une
				[$compact, $ends] = self::readCompact($text, $offset, self::IBAN_FOREIGN_MAX);

				if($isAnnounced and strlen($compact) >= self::IBAN_ANNOUNCED_MIN) {
					$isIban = TRUE;
				} else if(preg_match('/^[A-Za-z]{2}\d{2}$/', $start[0][0]) === 0) {
					$isIban = FALSE;
				} else {

					$isIban = FALSE;

					for($length = strlen($compact); $length >= self::IBAN_FOREIGN_MIN; $length--) {
						if(self::isIbanValid(substr($compact, 0, $length))) {
							$ends = array_slice($ends, 0, $length);
							$isIban = TRUE;
							break;
						}
					}

				}

			}

			if($isIban) {
				$end = $ends[count($ends) - 1];
				$spans[] = [$offset, $end];
			}

		}

		return self::replaceSpans($text, array_map(fn(array $span) => [$span[0], $span[1], self::IBAN], $spans), $markers);

	}

	/** Une suite écrite comme un IBAN : collée, ou en blocs de quatre séparés d'un blanc. */
	private static function isIbanWritten(string $iban): bool {

		return (preg_match('/^[A-Za-z]{2}\d{2}(?:[ \x{00A0}]?[0-9A-Za-z]{4})*(?:[ \x{00A0}]?[0-9A-Za-z]{1,3})?$/u', $iban) === 1);

	}

	/**
	 * Un IBAN de l'espace SEPA, à clé juste, commence-t-il entre `$offset` (exclu) et `$end` ?
	 *
	 * @param array<int, array<int, array{0: ?string, 1: int}>> $starts les débuts lus par `maskIbans()`
	 */
	private static function hasIbanWithin(string $text, array $starts, int $offset, int $end): bool {

		foreach($starts as $start) {

			$position = $start[0][1];
			$country = strtoupper($start[1][0] ?? $start[2][0]);

			if($position <= $offset or $position >= $end or array_key_exists($country, self::IBAN_LENGTHS) === FALSE) {
				continue;
			}

			[$compact] = self::readCompact($text, $position, self::IBAN_LENGTHS[$country]);

			if(strlen($compact) === self::IBAN_LENGTHS[$country] and self::isIbanValid($compact)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Les `$length` premiers caractères alphanumériques à partir de `$offset`, et l'octet qui suit chacun :
	 * la lecture s'arrête au premier caractère qui n'est ni alphanumérique ni séparateur, ou après
	 * `IBAN_SEPARATORS_MAX` séparateurs de suite.
	 *
	 * @return array{0: string, 1: int[]}
	 */
	private static function readCompact(string $text, int $offset, int $length): array {

		$compact = '';
		$ends = [];
		$separators = 0;
		$position = $offset;
		$size = strlen($text);

		while($position < $size and strlen($compact) < $length) {

			$character = $text[$position];

			if(ctype_alnum($character)) {
				$compact .= strtoupper($character);
				$position++;
				$ends[] = $position;
				$separators = 0;
				continue;
			}

			$separator = self::getSeparatorLength($text, $position);

			if($separator === 0 or ++$separators > self::IBAN_SEPARATORS_MAX) {
				break;
			}

			$position += $separator;

		}

		return [$compact, $ends];

	}

	/** La longueur en octets du séparateur qui commence à `$position`, 0 pour un autre caractère. */
	private static function getSeparatorLength(string $text, int $position): int {

		if(in_array($text[$position], [' ', "\t", "\n", "\r", '-', '.', '|', '/'], TRUE)) {
			return 1;
		} else if(substr($text, $position, 2) === "\u{00A0}") {
			return 2;
		} else if(substr($text, $position, 3) === "\u{202F}") {
			return 3;
		} else {
			return 0;
		}

	}

	/** La clé d'un IBAN (ISO 13616) : ses quatre premiers caractères passés à la fin, lettres en nombres, modulo 97 égal à 1. */
	private static function isIbanValid(string $iban): bool {

		$moved = substr($iban, 4).substr($iban, 0, 4);
		$digits = '';

		foreach(str_split($moved) as $character) {
			$digits .= ctype_alpha($character) ? (string)(ord($character) - 55) : $character;
		}

		$rest = 0;

		foreach(str_split($digits, 7) as $chunk) {
			$rest = (int)(($rest.$chunk) % 97);
		}

		return ($rest === 1);

	}

	/**
	 * Le motif d'une suite de chiffres et de lettres, séparateurs quelconques entre deux caractères.
	 * - Un SIREN se cherche aussi au bout du numéro de TVA intracommunautaire qui le porte (`FR12` ou `FRX2`
	 *   puis le SIREN), et sans borne de fin : le SIRET collé ou une lettre lue par l'OCR le suivent.
	 * - Un numéro de compte de onze caractères ou plus se cherche sans borne : il est collé au guichet et à
	 *   la clé quand le RIB s'écrit d'un tenant, et une suite aussi longue ne se rencontre pas par hasard.
	 * - Plus court, il se borne des deux côtés.
	 */
	private static function getCharactersPattern(string $value, string $kind): string {

		[$before, $after] = match($kind) {
			self::SIREN => ['(?:(?<![0-9A-Za-z])|(?<=[A-Z]{2}[0-9A-Z]{2})|(?<=[A-Z]{2} [0-9A-Z]{2}))', ''],
			self::ACCOUNT => (strlen($value) >= self::ACCOUNT_UNBOUNDED) ? ['', ''] : ['(?<![0-9A-Za-z])', '(?![0-9A-Za-z])'],
		};

		return '/'.$before.implode('[\s.\-\x{00A0}\x{202F}]?', array_map(fn(string $character) => preg_quote($character, '/'), str_split($value))).$after.'/iu';

	}

	/**
	 * Chaque numéro de téléphone du texte, quel qu'en soit le titulaire :
	 * - français, `0` et un chiffre puis quatre paires d'un même séparateur (`06 39 98 56 78`), ou collé
	 *   (`0639985678`) ou de séparateurs mêlés (`0639.98.56.78`, `06/39/98/56/78`) quand un mot de
	 *   `PHONE_ANNOUNCE_WORDS` l'annonce ;
	 * - `+33` ou `0033`, `(0)` facultatif, puis neuf chiffres, séparateurs libres ;
	 * - un autre indicatif, `+` puis 8 à 15 chiffres en tout.
	 * Ni lettre ni chiffre ne le touche, ni une décimale : un SIRET, un numéro de TVA, un montant, une date
	 * (`01.02.2026`, le séparateur ne tient pas) ou un numéro de facture qui n'est pas annoncé restent.
	 *
	 * @param array<string, string> $markers
	 */
	private static function maskPhones(string $text, array &$markers): string {

		$after = '(?![0-9A-Za-z]|[.,]\d)';
		$separator = '[ .\-\x{00A0}\x{202F}]';

		$always = fn(string $match, int $offset) => TRUE;
		// `mb_strcut()` coupe entre deux caractères : un octet orphelin ferait échouer le motif `u`
		$isAnnounced = fn(string $match, int $offset) => (preg_match(self::PHONE_ANNOUNCE_WORDS, mb_strcut($text, max(0, $offset - self::PHONE_ANNOUNCE), min(self::PHONE_ANNOUNCE, $offset))) === 1);
		$isLong = fn(string $match, int $offset) => in_array(strlen(preg_replace('/\D/', '', $match)), range(8, 15), TRUE);

		$patterns = [
			['/(?<![0-9A-Za-z+,.])0[1-9]('.$separator.')\d{2}(?:\1\d{2}){3}'.$after.'/u', $always],
			['/(?<![0-9A-Za-z+,.])0[1-9]\d{8}'.$after.'/u', $isAnnounced],
			['/(?<![0-9A-Za-z+,.])0[1-9](?:[ .\-\/\x{00A0}\x{202F}]?\d{2}){4}'.$after.'/u', $isAnnounced],
			['/(?<![0-9A-Za-z])(?:\+|00)'.$separator.'?33'.$separator.'?(?:\(0\)'.$separator.'?)?[1-9](?:'.$separator.'?\d{2}){4}'.$after.'/u', $always],
			['/(?<![0-9A-Za-z])\+(?!33)\d{1,3}(?:'.$separator.'?\(?\d{1,4}\)?){2,6}'.$after.'/u', $isLong],
		];

		$spans = [];

		foreach($patterns as [$pattern, $condition]) {

			preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE);

			foreach($matches[0] as [$match, $offset]) {

				$isPhone = $condition($match, $offset);

				$end = $offset + strlen($match);

				foreach($spans as [$from, $to]) {
					if($offset < $to and $end > $from) {
						$isPhone = FALSE;
					}
				}

				if($isPhone) {
					$spans[] = [$offset, $end, self::PHONE];
				}

			}

		}

		return self::replaceSpans($text, $spans, $markers);

	}

	/**
	 * Un numéro de téléphone, à la française (`06 39 98 56 78`) ou à l'internationale (`+33 6 39 98 56 78`,
	 * `+33 (0)6…`), quels que soient ses séparateurs.
	 */
	private static function getPhonePattern(string $phone): string {

		$digits = preg_replace('/\D/', '', $phone);

		if(str_starts_with($digits, '33')) {
			$digits = '0'.substr($digits, 2);
		}

		// Un numéro d'un autre pays, ses chiffres à la suite, séparateurs libres, `+` ou `00` devant
		if(str_starts_with($digits, '0') === FALSE) {
			return '/(?<![0-9A-Za-z])(?:00[\s.\-\x{00A0}\x{202F}]?)?'.implode('[\s.\-\x{00A0}\x{202F}()]?', str_split($digits)).'(?![0-9A-Za-z])/u';
		}

		$separator = '[\s.\-\x{00A0}\x{202F}]?';
		$national = substr($digits, 1);
		$rest = implode($separator, str_split($national));

		return '/(?<![0-9A-Za-z])(?:0'.$separator.'|(?:\+|00)'.$separator.'33'.$separator.'(?:\(0\)'.$separator.')?)'.$rest.'(?![0-9A-Za-z])/u';

	}

	/**
	 * Les noms : les mots du texte, sans casse, accents ni ponctuation, comparés à ceux de chaque valeur,
	 * à une lettre près sur les mots longs, les plus longues valeurs d'abord. Puis la forme collée d'un nom
	 * de plusieurs mots, dans un mot du texte qui la contient (`www.gaecdumoulin.fr`), mot masqué entier.
	 *
	 * @param array<string, string[]> $values
	 * @param array<string, string> $markers
	 */
	private static function maskWords(string $text, array $values, array &$markers): string {

		$candidates = [];

		foreach([self::STRUCTURE, self::ADDRESS, self::PERSON] as $kind) {
			foreach($values[$kind] as $value) {
				$candidates[] = [$kind, explode(' ', self::normalize($value))];
			}
		}

		usort($candidates, fn(array $a, array $b) => [count($b[1]), strlen(implode('', $b[1]))] <=> [count($a[1]), strlen(implode('', $a[1]))]);

		preg_match_all('/'.self::getMarkerPattern().'|[\p{L}\p{N}]+/u', $text, $matches, PREG_OFFSET_CAPTURE);

		// Les mots du texte hors marqueurs déjà posés : [début, fin, mot normalisé]
		$words = [];

		foreach($matches[0] as [$word, $offset]) {

			if($word[0] === '[') {
				$words[] = NULL;
				continue;
			}

			$words[] = [$offset, $offset + strlen($word), str_replace(' ', '', self::normalize($word))];

		}

		$taken = array_fill(0, count($words), FALSE);
		$spans = [];

		foreach($candidates as [$kind, $tokens]) {

			$size = count($tokens);

			for($position = 0; $position + $size <= count($words); $position++) {

				if(self::isWindow($words, $taken, $position, $tokens) === FALSE) {
					continue;
				}

				for($index = $position; $index < $position + $size; $index++) {
					$taken[$index] = TRUE;
				}

				$spans[] = [$words[$position][0], $words[$position + $size - 1][1], $kind];

			}

			$glued = implode('', $tokens);

			if($size < 2 or strlen($glued) < self::GLUED_MIN) {
				continue;
			}

			foreach($words as $position => $word) {

				if($word !== NULL and $taken[$position] === FALSE and str_contains($word[2], $glued)) {
					$taken[$position] = TRUE;
					$spans[] = [$word[0], $word[1], $kind];
				}

			}

		}

		return self::replaceSpans($text, $spans, $markers);

	}

	/**
	 * Chaque morceau `[début, fin, sorte]` remplacé par son marqueur. Les marqueurs se numérotent dans
	 * l'ordre du texte, puis se posent depuis la fin, pour que chaque remplacement laisse en place les
	 * positions des morceaux qui le précèdent.
	 *
	 * @param array<string, string> $markers
	 */
	private static function replaceSpans(string $text, array $spans, array &$markers): string {

		usort($spans, fn(array $a, array $b) => $a[0] <=> $b[0]);

		$replacements = [];

		foreach($spans as [$from, $to, $kind]) {
			$replacements[] = [$from, $to, self::getMarker($kind, substr($text, $from, $to - $from), $markers)];
		}

		foreach(array_reverse($replacements) as [$from, $to, $marker]) {
			$text = substr($text, 0, $from).$marker.substr($text, $to);
		}

		return $text;

	}

	private static function isWindow(array $words, array $taken, int $position, array $tokens): bool {

		foreach($tokens as $index => $token) {

			$word = $words[$position + $index];

			if($word === NULL or $taken[$position + $index]) {
				return FALSE;
			}

			if(
				$word[2] !== $token and (
					strlen($token) < self::FUZZY_MIN or
					levenshtein($word[2], $token) > 1
				)
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * @param array<string, string> $markers
	 */
	private static function replace(string $pattern, string $kind, string $text, array &$markers): string {

		// Une closure par référence : une fonction fléchée recevrait une copie de `$markers`, et le marqueur posé ne s'y garderait pas
		return preg_replace_callback($pattern, function(array $match) use($kind, &$markers) {
			return self::getMarker($kind, $match[0], $markers);
		}, $text);

	}

	/**
	 * Le marqueur de `$value`, celui qu'elle a déjà reçu dans cet appel, ou le suivant de sa sorte.
	 *
	 * @param array<string, string> $markers
	 */
	private static function getMarker(string $kind, string $value, array &$markers): string {

		$number = 0;

		foreach($markers as $marker => $valueMarked) {

			if(str_starts_with($marker, '['.$kind.'_') === FALSE) {
				continue;
			}

			if($valueMarked === $value) {
				return $marker;
			}

			$number++;

		}

		$marker = '['.$kind.'_'.($number + 1).']';
		$markers[$marker] = $value;

		return $marker;

	}

	/** Le motif d'un marqueur, sans délimiteurs : un modèle peut le recopier en minuscules. */
	private static function getMarkerPattern(): string {

		return '\[(?:'.implode('|', [self::STRUCTURE, self::ADDRESS, self::PERSON, self::EMAIL, self::PHONE, self::SIREN, self::IBAN, self::ACCOUNT]).')_\d+\]';

	}

	/** Sans casse, sans accents, les mots séparés d'une seule espace. */
	private static function normalize(string $value): string {

		$value = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $value);

		return trim(preg_replace('/[^a-z0-9]+/', ' ', $value));

	}

}
?>
