<?php
namespace bank;

/**
 * Le libellé d'une opération bancaire, découpé pour la liste des opérations en un titre, le nom de la
 * contrepartie, un motif, ce que l'opération paie, et un contexte, la nature de l'opération puis ses
 * références.
 *
 * La découpe ne lit que ce que la banque envoie : la première ligne du libellé porte en général la nature
 * puis le tiers (« PRLV SEPA BIOCOOP »), les suivantes le motif et les références. La recherche reste sur
 * le libellé brut : ce que la découpe retire, une forme juridique, un mandat ou le nom de la structure,
 * trouve encore l'opération.
 */
class MemoLib {

	/**
	 * Le début du libellé qui dit la nature de l'opération, du motif le plus long au plus court : le premier
	 * qui reconnaît le début du libellé l'emporte.
	 */
	private const NATURES = [
		'/^virement en votre faveur(?: |$)/iu' => 'transferIn',
		'/^vir(?:ement)? (?:sepa )?(?:inst )?(?:recu|reçu)(?: |$)/iu' => 'transferIn',
		'/^virement (?:instantane |instantané )?de(?: |$)/iu' => 'transferIn',
		'/^vir\.? de(?: |$)/iu' => 'transferIn',
		'/^virement (?:emis|émis)(?: |$)/iu' => 'transferOut',
		'/^virement (?:permanent )?pour(?: |$)/iu' => 'transferOut',
		'/^vir(?:ement)?(?: |$)/iu' => 'transfer',
		'/^(?:prlv|prel|prelevement|prélèvement)(?: |$)/iu' => 'directDebit',
		'/^facture carte du(?: |$)/iu' => 'card',
		'/^(?:paiement par carte|paiement psc|paiement cb|achat cb|carte|cb)(?: x?\d{4})?(?: \d{2}\/\d{2})?(?: |$)/iu' => 'card',
		'/^(?:remise (?:carte|cb)(?: |$)|remcb(?=\d| |$))/iu' => 'cardDeposit',
		'/^(?:remise de (?:\d+ )?(?:cheques?|chèques?|chq)|rem(?:ise)? chq|remise (?:cheques?|chèques?))(?: |$)/iu' => 'checkDeposit',
		'/^(?:cheque|chq|chèque)(?: n° ?| |$)/iu' => 'check',
		'/^(?:versement d\'? ?esp[eè]ces|versement esp[eè]ces|vrst|d[eé]p[oô]t esp(?:[eè]ces?)?)(?: |$)/iu' => 'cashDeposit',
		'/^(?:retrait dab|retrait)(?: |$)/iu' => 'withdrawal',
		'/^(?:remboursement de pr[eê]t|(?:ech|echeance|échéance) pr[eê]t)(?: dont)?(?: int| cap| ass| cap\+in)?(?: |$)/iu' => 'loanRepayment',
		'/^r[ée]alisation de pr[eê]t(?: |$)/iu' => 'loanDisbursement',
		'/^(?:cotisation|cotis|abon)(?: |$)/iu' => 'subscription',
		'/^(?:(?:commission|com|frais)(?: commission)?(?: |$)|comcb(?=\d| |$))/iu' => 'fees',
	];

	/**
	 * Les codes d'opération qui se lisent sans connaître la banque, ceux de Qonto et de Revolut, dont le
	 * libellé ne dit souvent que le tiers. Un code numérique (« 05 », « 214 ») change de sens d'une banque à
	 * l'autre et ne dit rien ici. Le code se lit avant son sous-code, le premier point compris.
	 */
	private const CODE_NATURES = [
		'Card' => 'card',
		'CARD_PAYMENT' => 'card',
		'Transfer' => 'transfer',
		'TRANSFER' => 'transfer',
		'ATM' => 'withdrawal',
		'CHARGE' => 'fees',
	];

	/**
	 * Les frais et les cotisations sont des lignes que la banque rédige pour elle-même (« FRAIS LIES A VOTRE
	 * PRET », « COTISATION TRIMESTRIELLE ») : elles se lisent entières, la nature n'y précède aucun tiers.
	 */
	private const BANK_NATURES = ['fees', 'subscription'];

	/** Les natures que suit le nom d'un tiers. */
	private const TIERS_NATURES = ['transfer', 'transferIn', 'transferOut', 'directDebit'];

	/** Les natures qui n'ont pas de motif : ce qui suit le commerçant ou la nature est un lieu, une date, un numéro. */
	private const NO_MOTIF_NATURES = ['card', 'cardDeposit', 'checkDeposit', 'check', 'cashDeposit', 'withdrawal', 'loanRepayment', 'loanDisbursement'];

	/**
	 * Les mots que les banques écrivent entre la nature et le tiers (« VIR SEPA INST RECU », « CHEQUE EMIS »,
	 * « PRÉLÈVEMENT - »), ou qui répètent la nature (« REMISE CARTE REMISE CARTE ») : ils ne nomment personne.
	 */
	private const NATURE_LINKS = ['-', 'de', 'inst', 'sepa', 'recu', 'reçu', 'emis', 'émis', 'vers', 'web', 'europeen', 'européen', 'vir', 'virement', 'remise', 'carte', 'cb', 'depot', 'dépôt', 'gab', 'dab', 'cheque', 'cheques', 'chèque', 'chèques', 'chq', 'depuis', 'especes', 'espèces', 'espece', 'espèce', "d'especes", "d'espèces", 'automate', 'par'];

	/** Les mots qui annoncent une référence : le nom du tiers s'arrête au premier d'entre eux. */
	private const NAME_STOP = ['fa', 'fact', 'facture', 'factures', 'ref', 'réf', 'n°', 'no', 'cde', 'commande', 'virement', 'vir', 'paiement', 'echeance', 'échéance', 'remboursement', 'acompte', 'avoir', 'motif', 'carte'];

	/** Les formes juridiques, qui ne disent rien du tiers et sortent du titre. */
	private const LEGAL_FORMS = ['sas', 'sarl', 'scea', 'gaec', 'earl', 'eurl', 'sa', 'ste', 'societe', 'société', 's.a.r.l.', 's.a.s.', 'g.a.e.c.', 'e.a.r.l.', 's.a.r.l', 's.a.s', 'g.a.e.c', 'e.a.r.l', 'sci', 'scop', 'ei'];

	/** Les civilités, qui ne disent rien du tiers et sortent du titre. */
	private const CIVILITIES = ['m', 'm.', 'mr', 'mr.', 'mme', 'mlle', 'mle', 'madame', 'monsieur', 'mmes', 'mm'];

	/** Les civilités, les articles et les conjonctions, qui ne comptent pas dans la longueur du nom. */
	private const NAME_LINKS = ['m', 'mr', 'mme', 'mlle', 'mle', 'madame', 'monsieur', 'ou', 'et', 'm.ou', 'de', 'du', 'la', 'le', 'les', 'sas', 'sarl', 'scea', 'gaec', 'earl', 's.a.r.l.', 'sa'];

	/** Les mots d'une échéance ou d'une remise qui ne disent pas à quoi se rapporte l'opération. */
	private const MOTIF_WORDS = ['dont', 'cap', 'int', 'ass', 'capital', 'interets', 'intérêts', 'assurance', 'echeance', 'échéance', 'pret', 'prêt', 'date', 'les', 'des', 'cheque', 'cheques', 'chèque', 'chèques', 'especes', 'espèces', 'com'];

	/** Les mots qui annoncent une valeur sans en être une : une référence qui n'en porte plus d'autres ne dit rien. */
	private const EMPTY_WORDS = ['ref', 'réf', 'reference', 'référence', 'motif', 'notprovided', 'compte', 'carte', 'numero', 'numéro', 'no', 'n°', 'eur', 'cb', 'num', 'tpe', 'votre', 'vir', 'de', 'virement', 'instantane', 'instantané', 'et', 'and'];

	/** Les natures où « CARTE 1234 » est le numéro de la carte qui a payé, et non une année ou un motif. */
	private const CARD_NATURES = ['card', 'withdrawal'];

	/** Au-delà de quatre mots, ce qui suit la nature n'est plus un nom mais une phrase. */
	private const NAME_WORDS = 4;

	/**
	 * Pose sur chaque opération `memoTitle`, `memoNature` (une clé de `CashflowUi::getMemoNatures()`, ou
	 * NULL), `memoMotif` et `memoReferences`, la liste des références dans l'ordre du libellé.
	 */
	public static function attach(\structure\Structure $eStructure, \Collection $cCashflow): void {

		// La banque écrit le nom du titulaire du compte, qui peut être la raison sociale plutôt que le nom d'usage
		$structureNames = array_unique(array_filter([$eStructure['name'], $eStructure['legalName']]));

		foreach($cCashflow as $eCashflow) {

			[$eCashflow['memoTitle'], $eCashflow['memoNature'], $eCashflow['memoMotif'], $eCashflow['memoReferences']] = self::split($eCashflow, $structureNames);

		}

	}

	/**
	 * La nature que le libellé écrit en tête (une clé de `CashflowUi::getMemoNatures()`), ou NULL : la même
	 * lecture que `split()`, sur le libellé seul, pour qui n'a chargé ni les lignes d'Enable Banking ni le
	 * code de la banque.
	 */
	public static function getNatureByLabel(string $label): ?string {

		return self::splitLine(self::normalize($label), FALSE)[0];

	}

	/**
	 * `$structureNames` sont les noms de la structure qui tient le compte : la banque l'écrit souvent dans le
	 * libellé, parfois tronqué, et il ne dit rien de l'opération.
	 *
	 * @param string[] $structureNames
	 *
	 * @return array{0: string, 1: ?string, 2: string, 3: string[]} Le titre, la nature, le motif et les références
	 */
	public static function split(Cashflow $eCashflow, array $structureNames = []): array {

		$counterparty = self::removeCivility(self::removeLegalForm(self::normalize($eCashflow['name'] ?? '')));

		// Le libellé d'Enable Banking garde ses lignes, celui d'un relevé OFX ou PDF tient en une seule.
		// Seul le premier nomme sa contrepartie dans `name` : un relevé OFX y met le début du libellé.
		$isRemittance = ($eCashflow['remittance'] !== NULL);

		if($isRemittance) {
			$source = self::normalize(implode(' ', $eCashflow['remittance']));
			$lines = self::prepareLines($eCashflow['remittance']);
		} else {
			// Un libellé d'un seul caractère (« . ») ne dit rien : la banque a mis le libellé dans `name`, qui
			// se découpe à sa place
			$memo = self::normalize($eCashflow['memo'] ?? '');
			$line = (mb_strlen($memo) > 1) ? $memo : self::normalize($eCashflow['name'] ?? '');
			$source = $line;
			$lines = ($line !== '') ? self::prepareLines([$line]) : [];
			$counterparty = '';
		}

		// Le libellé dit la nature quand il la porte, le code de la banque à défaut
		$codeNature = self::CODE_NATURES[explode('.', $eCashflow['transactionCode'] ?? '')[0]] ?? NULL;

		if($lines === []) {
			return [self::capitalize($counterparty), $codeNature, '', []];
		}

		[$nature, $name, $reference, $rest] = self::splitLine($lines[0], $isRemittance === FALSE);

		// La Banque Postale écrit la nature seule sur la première ligne (« VIREMENT INSTANTANE DE ») et le
		// tiers, entier, sur la suivante
		if($nature !== NULL and $rest === '' and count($lines) > 1 and in_array($nature, self::TIERS_NATURES, TRUE)) {

			array_shift($lines);

			$name = self::removeLegalForm($lines[0]);
			$reference = '';

		}

		// Le Crédit Mutuel écrit la ville après la nature et le commerçant sur la ligne suivante, que le
		// numéro de carte ferme (« PAIEMENT CB 2610 RIOM », « BOULANGERIE MARTIN CARTE 1234 »)
		if(in_array($nature, ['card', 'withdrawal'], TRUE) and count($lines) > 1 and preg_match('/^(.+?) carte \d{4}$/iu', $lines[1], $match)) {

			$reference = trim($reference.' '.$name);
			$name = self::removeLegalForm($match[1]);
			$lines[1] = '';

		}

		// Une civilité ouvre le nom d'une personne, jamais celui d'un commerçant (« MR BRICOLAGE »)
		if($nature !== 'card') {
			$name = self::removeCivility($name);
		}

		$references = [];

		// Les frais et les cotisations se lisent jusqu'au premier nombre (« FRAIS ARRETE AU », puis la date),
		// et la nature, que la ligne porte déjà, ne se répète pas dessous
		$isBankLine = FALSE;

		if(in_array($nature, self::BANK_NATURES, TRUE)) {

			$words = explode(' ', $lines[0]);
			$cut = 0;

			while($cut < count($words) and preg_match('/\d/u', $words[$cut]) === 0) {
				$cut++;
			}

			if($cut > 0) {
				$isBankLine = TRUE;
				$lines[0] = implode(' ', array_slice($words, 0, $cut));
				$reference = implode(' ', array_slice($words, $cut));
			} else {
				$name = '';
				$reference = $rest;
			}

		}

		$isTiers = FALSE;

		// Le nom lu dans le libellé, quand la banque en donne un autre : il se lit dans le contexte, jamais
		// comme motif
		$otherName = '';

		if($isBankLine) {
			$title = $lines[0];
		} else if($counterparty !== '') {

			$title = $counterparty;
			$isTiers = TRUE;

			// Le nom lu dans le libellé n'a rien à ajouter au titre quand il est celui que la banque donne
			if($name !== '' and self::contains($counterparty, $name) === FALSE and self::contains($name, $counterparty) === FALSE) {
				$otherName = self::capitalize($name);
			}

		} else if($name !== '') {
			$title = $name;
			$isTiers = TRUE;
		} else if($nature !== NULL and self::isMotif($reference)) {
			// Sans tiers, le motif que la banque écrit après la nature fait le titre, comme sur son
			// application (« FA-2026-425 SAS La Fournée », la nature dessous)
			$title = $reference;
			$reference = '';
		} else if($nature !== NULL) {
			$title = NULL;
		} else {
			$title = $lines[0];
			$reference = '';
		}

		if($reference !== '') {
			$references[] = $reference;
		}

		// Une ligne que la banque répète, ou qu'une ligne précédente porte déjà, ne se lit qu'une fois
		$seen = [mb_strtolower($lines[0])];

		foreach(array_slice($lines, 1) as $line) {

			$lineLower = mb_strtolower($line);

			if($line === '' or array_any($seen, fn(string $previous) => str_contains($previous, $lineLower))) {
				continue;
			}

			$seen[] = $lineLower;

			// Le donneur d'ordre redit sur sa ligne (« VIR DE M V CRETIN OU MLE E DELAN ») complète le tiers
			// que la première ligne a coupé
			if($title !== NULL and $isTiers and preg_match('/^vir(?:ement|\.)? de (.+)$/iu', $line, $match)) {

				$payer = self::removeCivility(self::removeLegalForm($match[1]));

				if(self::contains($payer, $title) and $title !== $counterparty) {
					$title = $payer;
					continue;
				} else if(self::contains($title, $payer)) {
					continue;
				}

			}

			// La banque coupe la première ligne et la répète entière sur la suivante
			// (« Facture FA-2026-429 Sept 26 Brun », puis « … Brunel Celine ») : la ligne entière la remplace
			if($title !== NULL and $title !== $counterparty and str_starts_with($lineLower, mb_strtolower($title))) {
				$title = $line;
				continue;
			}

			$references[] = $line;

		}

		// Seul le nom d'un tiers se retire des références, pas les mots d'un motif ou d'une ligne de frais
		$titleWords = $isTiers ?
			array_values(array_diff(self::words($title), self::NAME_STOP)) :
			[];

		$references = array_values(array_filter(
			array_map(fn(string $reference) => self::cleanReference($reference, $titleWords, $structureNames, $nature ?? $codeNature), $references),
			fn(string $reference) => $reference !== ''
		));

		$references = self::removeIncluded($references, $title ?? '');

		// Le motif est ce que l'opération paie : le premier mot qui le dit, ou un numéro de facture. Un
		// paiement par carte, un retrait ou une remise n'en ont pas, ce qui suit le commerçant est sa ville
		$motif = '';

		if($title !== NULL and in_array($nature, self::NO_MOTIF_NATURES, TRUE) === FALSE) {

			foreach($references as $index => $reference) {

				if(self::isMotif($reference) or self::isInvoice($reference)) {
					$motif = $reference;
					unset($references[$index]);
					break;
				}

			}

		}

		if($otherName !== '') {
			array_unshift($references, $otherName);
		}

		$card = self::getCard($source, $nature ?? $codeNature);

		if($card !== '') {
			$references[] = $card;
		}

		return [
			($title !== NULL) ? self::capitalize($title) : '',
			$isBankLine ? NULL : ($nature ?? $codeNature),
			$motif,
			array_values($references),
		];

	}

	/**
	 * Le numéro de la carte qui a payé, tel que la banque le masque (« 0000XXXXXXXX1234 », « ****1234 »,
	 * « X1234 », « 000000******8 ») : c'est sous cette forme que la structure le retrouve sur sa carte et sur
	 * l'espace de sa banque, et il dit laquelle a servi quand elle en a plusieurs. « PAIEMENT CB 2610 » et
	 * « CARTE 23/10/26 » portent une date, pas un numéro. Un numéro en clair (« CARTE 1234 ») ne se lit que
	 * sur un paiement ou un retrait par carte : ailleurs, « ADHESION CARTE 2026 » nomme une année.
	 */
	private static function getCard(string $memo, ?string $nature): string {

		if(preg_match('/\b(\d*[\*X]{4,}\d+)\b|\bcb(\*+\d{4})\b/iu', $memo, $match)) {
			return 'Carte '.mb_strtoupper(implode('', array_slice($match, 1)));
		}

		if(
			in_array($nature, self::CARD_NATURES, TRUE) and
			preg_match('/\bcarte (?:numero |numéro |no )?(x?\d{3,4})\b(?!\/)/iu', $memo, $match)
		) {
			return 'Carte '.mb_strtoupper($match[1]);
		}

		return '';

	}

	/**
	 * Remet les lignes de la banque dans la forme que la découpe attend : les espaces repliées, les champs
	 * étiquetés d'une seule ligne (« /DE … /MOTIF … /REF … » chez Hello Bank, « ID EMETTEUR/… MDT/… LIB/… »
	 * d'un prélèvement) dépliés en lignes, et la ligne de carte de la Banque Populaire, qui ne porte que la
	 * date et le numéro de carte, réunie au commerçant de la ligne suivante.
	 *
	 * @param string[] $remittance
	 * @return string[]
	 */
	private static function prepareLines(array $remittance): array {

		$lines = [];

		foreach($remittance as $line) {

			// Des étiquettes « /DE », « /MOTIF », « /REF » : la nature, puis le tiers, le motif et la
			// référence chacun sur sa ligne, dans cet ordre quel que soit celui de la banque
			if(preg_match('/ \/(?:DE|MOTIF|REF)\b/u', $line)) {

				$parts = preg_split('/ ?\/(DE|MOTIF|REF)\b ?/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE);
				$fields = ['DE' => '', 'MOTIF' => '', 'REF' => ''];

				$lines[] = array_shift($parts);

				for($index = 0; $index < count($parts); $index += 2) {
					$fields[$parts[$index]] = trim($parts[$index + 1]);
				}

				array_push($lines, ...array_values($fields));
				continue;

			}

			// Les champs d'un prélèvement SEPA mis bout à bout : l'objet (LIB) et la référence (REF) se
			// lisent, le créancier (ID EMETTEUR), le mandat (MDT) et l'échéance (ECH) non
			if(preg_match('/ (?:ECH|ID EMETTEUR|MDT|REF|LIB)\//u', $line)) {

				$parts = preg_split('/ ?(ECH|ID EMETTEUR|MDT|REF|LIB)\//u', $line, -1, PREG_SPLIT_DELIM_CAPTURE);
				$lines[] = array_shift($parts);

				for($index = 0; $index < count($parts); $index += 2) {

					if(in_array($parts[$index], ['LIB', 'REF'], TRUE)) {
						$lines[] = trim($parts[$index + 1]);
					}

				}

				continue;

			}

			$lines[] = $line;

		}

		// La Banque Postale coupe ses lignes à 32 caractères et reporte un bout de mot sur la suivante
		// (« EDF clients parti », « iers ») : il ne se lit pas seul
		if(count($lines) > 1 and mb_strlen($lines[0]) === 32 and preg_match('/^\p{Ll}+$/u', $lines[1])) {
			array_splice($lines, 1, 1);
		}

		// La carte de la Banque Populaire : « 051026 CB****1234 », puis « BOULANGERIE MARTIN    FR RIOM », puis
		// le montant. Le commerçant s'arrête au grand blanc qui le sépare du pays et de la ville.
		if(count($lines) > 1 and preg_match('/^(\d{2})(\d{2})(\d{2}) CB\*+\d{4}$/u', trim($lines[0]), $match)) {

			$merchant = preg_split('/\s{3,}/u', trim($lines[1]))[0];
			array_splice($lines, 0, 2, ['CB '.$merchant, $match[1].'/'.$match[2].'/'.$match[3]]);

		}

		return array_values(array_filter(
			array_map(fn(string $line) => self::normalize(preg_replace('/^\* /u', '', trim($line))), $lines),
			fn(string $line) => $line !== ''
		));

	}

	/**
	 * Une ligne de relevé PDF écrite en casse mêlée met le tiers en minuscules et ouvre le motif par une
	 * capitale : `$cutAtCapital` arrête le nom à cette capitale. Une ligne d'Enable Banking garde la casse
	 * de la banque, où une capitale ouvre aussi bien un prénom qu'un nom, et ne coupe pas.
	 *
	 * @return array{0: ?string, 1: string, 2: string, 3: string} La nature, le nom, ce qui reste de la
	 *   ligne après le nom, et ce qui suit la nature
	 */
	private static function splitLine(string $line, bool $cutAtCapital): array {

		$nature = NULL;

		foreach(self::NATURES as $pattern => $key) {

			if(preg_match($pattern, $line, $match)) {
				$nature = $key;
				$line = mb_substr($line, mb_strlen($match[0]));
				break;
			}

		}

		$rest = $line;

		$words = ($line !== '') ? explode(' ', $line) : [];

		if($nature !== NULL) {

			while($words !== [] and in_array(mb_strtolower($words[0]), self::NATURE_LINKS, TRUE)) {
				array_shift($words);
			}

			$rest = implode(' ', $words);

		}

		// Un prélèvement écrit souvent son numéro de mandat avant le créancier, un paiement par carte ou un
		// retrait sa date avant le commerçant : le tiers se lit après eux, et eux passent dans le contexte
		$lead = [];

		if(in_array($nature, ['directDebit', 'card', 'withdrawal'], TRUE)) {

			while($words !== [] and preg_match('/\p{L}/u', $words[0]) === 0) {
				$lead[] = self::formatDate(array_shift($words));
			}

		}

		$mixed = (
			$cutAtCapital and
			array_any($words, self::isLowerFirst(...)) and
			array_any($words, self::isUpperFirst(...))
		);

		$name = [];
		$counted = 0;

		// Un commerçant peut porter deux chiffres (« PPG*ELEC44 »), pas un numéro de carte ou de magasin
		// (« CB*0000 », « FRCAV027 ») ; un tiers de virement aucun : un chiffre annonce la référence
		$isNameWord = ($nature === 'card') ?
			fn(string $word) => $word === '&' or (preg_match('/\p{L}/u', $word) === 1 and preg_match_all('/\d/u', $word) <= 2) :
			fn(string $word) => preg_match('/\d/u', $word) === 0;

		while($words !== [] and $counted < self::NAME_WORDS and $isNameWord($words[0])) {

			$word = trim(mb_strtolower($words[0]), '.:');

			if(in_array($word, self::NAME_STOP, TRUE) or ($mixed and $name !== [] and self::isUpperFirst($words[0]))) {
				break;
			}

			$taken = array_shift($words);
			$name[] = rtrim($taken, ',');

			if(in_array($word, self::NAME_LINKS, TRUE) === FALSE) {
				$counted++;
			}

			// Une virgule ferme la raison sociale (« Stripe technology europe, limited »)
			if(str_ends_with($taken, ',')) {
				break;
			}

		}

		// Le motif répété deux fois (« Essence duster Essence duster ») ne se lit qu'une fois
		for($size = intdiv(count($words), 2); $size > 0; $size--) {

			if(array_slice($words, -$size) === array_slice($words, -2 * $size, $size)) {
				$words = array_slice($words, 0, -$size);
				break;
			}

		}

		return [$nature, self::removeLegalForm(rtrim(implode(' ', $name), ' -')), implode(' ', [...$lead, ...$words]), $rest];

	}

	/**
	 * Une référence débarrassée de ce qui ne parle qu'à la banque : le nom de la structure, le mandat,
	 * l'identifiant de créancier, l'IBAN, le numéro de carte, le montant répété, et
	 * le nom du tiers que le titre porte déjà. Rend une chaîne vide quand il ne reste rien à lire.
	 *
	 * @param string[] $titleWords
	 * @param string[] $structureNames
	 */
	private static function cleanReference(string $reference, array $titleWords, array $structureNames, ?string $nature): string {

		foreach($structureNames as $structureName) {
			$reference = self::removeStructureName($reference, $structureName);
		}

		// Le mandat se lit derrière son étiquette, jusqu'à la fin de la ligne
		$reference = preg_replace('/\b(?:RUM|MDT)\b ?:? ?\S+.*$/iu', '', $reference);

		// Le numéro de carte, que getCard() rend sous une seule forme : masqué (« CB*0000 », « 000000******8 »)
		// partout, en clair (« CARTE 1234 ») sur un paiement par carte seulement
		$reference = preg_replace('/\bcarte (?:numero |numéro |no )?\d*[\*X]{4,}\d+\b|\bcb\*+\d{4}\b|\b\d*[\*X]{4,}\d+\b/iu', '', $reference);

		if(in_array($nature, self::CARD_NATURES, TRUE)) {
			$reference = preg_replace('/\bcarte (?:numero |numéro |no )?x?\d{3,4}\b(?!\/)/iu', '', $reference);
		}

		// Les zéros de remplissage d'un numéro de chèque (« 6014636/0000000/000000000 »)
		$reference = preg_replace('/(?:\/0{3,})+\b/u', '', $reference);

		// « FACT 221026 » est la date du paiement par carte
		$reference = preg_replace_callback('/\bfact (\d{2})(\d{2})(\d{2})\b/iu', fn(array $match) => $match[1].'/'.$match[2].'/'.$match[3], $reference);

		$words = array_values(array_filter(
			explode(' ', self::normalize($reference)),
			fn(string $word) => $word !== '' and self::isAccountIdentifier($word) === FALSE
		));

		// Le montant répété par la banque (« 12,40EUR 1 EURO = 1,000000 », « EUR 4,71 »)
		if(preg_match('/^(?:eur ?)?[\d ]*\d,\d{2}(?: ?eur)?(?: 1 euro = [\d,.]+)?$/iu', implode(' ', $words))) {
			return '';
		}

		// Le tiers que le titre porte déjà, en tête (« Virement de Aubry LIMOUZIN ») ou en fin de motif
		// (« Panier Amap de la Monne sept 2026 Colette Boudou »)
		if($titleWords !== []) {

			$isTitleWord = fn(string $word) => in_array(self::lower($word), $titleWords, TRUE);
			$isFiller = fn(string $word) => in_array(self::lower($word), ['vir', 'virement', 'de', 'du', 'des', 'la', 'le', 'les', 'ou', ...self::CIVILITIES, ...self::LEGAL_FORMS], TRUE);

			$start = 0;

			while($start < count($words) and ($isFiller($words[$start]) or $isTitleWord($words[$start]))) {
				$start++;
			}

			if($start > 0 and array_any(array_slice($words, 0, $start), $isTitleWord)) {
				$words = array_slice($words, $start);
			}

			$end = count($words);

			while($end > 0 and ($isFiller($words[$end - 1]) or $isTitleWord($words[$end - 1]))) {
				$end--;
			}

			if($end < count($words) and array_any(array_slice($words, $end), $isTitleWord)) {
				$words = array_slice($words, 0, $end);
			}

		}

		if(array_all($words, fn(string $word) => self::lower($word) === '' or in_array(self::lower($word), self::EMPTY_WORDS, TRUE))) {
			return '';
		}

		$reference = trim(implode(' ', $words), ' -:/');

		// Une lettre seule (« D », « S ») est un reste de ligne coupée
		return (mb_strlen($reference) > 1) ? $reference : '';

	}

	/**
	 * Le nom de la structure, entier ou tronqué par la banque (« GAEC LES JARDINS DE TALL »), sort de la
	 * référence. Il faut au moins deux mots du nom hors des articles, pour ne pas retirer ce que d'autres noms
	 * partagent : « La Ferme » est le début de mille noms de structures.
	 */
	private static function removeStructureName(string $reference, string $structureName): string {

		$articles = ['la', 'le', 'les', 'de', 'du', 'des', 'et'];
		$nameWords = self::words(self::removeLegalForm(self::normalize($structureName)));

		// L'article qui ouvre le nom, que la banque omet souvent, se retire avec lui s'il le précède (plus bas)
		while($nameWords !== [] and in_array($nameWords[0], $articles, TRUE)) {
			array_shift($nameWords);
		}

		if(count($nameWords) < 2) {
			return $reference;
		}

		$words = explode(' ', $reference);

		for($start = 0; $start < count($words); $start++) {

			$matched = 0;
			$significant = 0;

			while($start + $matched < count($words) and $matched < count($nameWords)) {

				$word = self::lower($words[$start + $matched]);
				$isArticle = in_array($nameWords[$matched], $articles, TRUE);

				if($word === $nameWords[$matched]) {
					$matched++;
					$significant += $isArticle ? 0 : 1;
				} else {

					// Le mot que la banque a coupé (« TALL ») finit le nom, d'une seule lettre quand le libellé
					// s'arrête sur lui (« JARDINS DE T »)
					$isLast = ($start + $matched === count($words) - 1);

					if((mb_strlen($word) >= 3 or $isLast) and $word !== '' and str_starts_with($nameWords[$matched], $word)) {
						$matched++;
						$significant++;
					}

					break;

				}

			}

			if($significant >= 2) {

				$from = $start;

				// La forme juridique et l'article qui précèdent le nom partent avec lui (« GAEC LES JARDINS »)
				while($from > 0 and in_array(self::lower($words[$from - 1]), [...self::LEGAL_FORMS, 'les', 'la', 'le'], TRUE)) {
					$from--;
				}

				array_splice($words, $from, $start + $matched - $from);
				return implode(' ', $words);

			}

		}

		return $reference;

	}

	/**
	 * Un identifiant de compte, qui ne dit rien de l'opération : celui du créancier SEPA (« FR49ZZZ000001 »,
	 * « FR49EXE000001 ») ou un IBAN. Les autres codes, même longs (« CK3W26282M064621 »), sont la référence de l'opération que la
	 * banque et le tiers retrouvent : ils restent.
	 */
	private static function isAccountIdentifier(string $word): bool {

		// Le créancier SEPA porte un code d'activité, ZZZ le plus souvent, que sa clé ne couvre pas : elle se
		// calcule sur l'identifiant national suivi du pays
		if(preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{3}[A-Z0-9]{1,28}$/u', $word) and self::hasKey(substr($word, 7).substr($word, 0, 4))) {
			return TRUE;
		}

		if(preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/u', $word) === 0) {
			return FALSE;
		}

		// La Banque Postale écrit l'IBAN du tiers tronqué, sa clé ne se vérifie plus : un compte français se
		// reconnaît à sa clé, son code banque et son code guichet, tous en chiffres
		if(preg_match('/^FR\d{12}/u', $word)) {
			return TRUE;
		}

		// Un mandat étranger peut avoir la forme d'un IBAN (« MD24082W630072562 ») : seule sa clé le distingue
		return self::hasKey(substr($word, 4).substr($word, 0, 4));

	}

	/** La clé ISO 7064 mod 97 d'un IBAN ou d'un identifiant de créancier SEPA, les lettres comptant pour 10 à 35. */
	private static function hasKey(string $code): bool {

		$digits = '';

		foreach(str_split($code) as $character) {
			$digits .= ctype_alpha($character) ? (string)(ord(strtoupper($character)) - 55) : $character;
		}

		$remainder = 0;

		foreach(str_split($digits, 7) as $chunk) {
			$remainder = (int)($remainder.$chunk) % 97;
		}

		return $remainder === 1;

	}

	/** Une référence qui ne fait que redire une autre, ou le titre, ne se lit qu'une fois. */
	private static function removeIncluded(array $references, string $title): array {

		$kept = [];

		foreach($references as $index => $reference) {

			$lower = mb_strtolower($reference);

			if(self::contains($title, $reference)) {
				continue;
			}

			$isIncluded = FALSE;

			foreach($references as $otherIndex => $other) {

				if($otherIndex !== $index and mb_strtolower($other) !== $lower and str_contains(mb_strtolower($other), $lower)) {
					$isIncluded = TRUE;
					break;
				}

			}

			if($isIncluded === FALSE) {
				$kept[] = $reference;
			}

		}

		return $kept;

	}

	/**
	 * La forme juridique ne dit rien du tiers : elle sort du titre, en tête comme en fin, sauf si elle est
	 * tout le nom.
	 */
	private static function removeLegalForm(string $name): string {

		$words = ($name !== '') ? explode(' ', $name) : [];

		$isRemoved = FALSE;

		while(count($words) > 1 and in_array(mb_strtolower($words[0]), self::LEGAL_FORMS, TRUE)) {
			array_shift($words);
			$isRemoved = TRUE;
		}

		// Le « de » de « SARL DE LA FERME » appartient à la forme juridique
		if($isRemoved and count($words) > 1 and mb_strtolower($words[0]) === 'de') {
			array_shift($words);
		}

		while(count($words) > 1 and in_array(mb_strtolower($words[array_key_last($words)]), self::LEGAL_FORMS, TRUE)) {
			array_pop($words);
		}

		return implode(' ', $words);

	}

	/**
	 * La civilité en tête du nom ne dit rien du tiers (« MR OU MME GUILLAUD-BACHET JOHANN ») : elle sort
	 * du titre, sauf si elle est tout le nom.
	 */
	private static function removeCivility(string $name): string {

		$words = ($name !== '') ? explode(' ', $name) : [];

		while(count($words) > 1 and in_array(mb_strtolower($words[0]), [...self::CIVILITIES, 'ou', '-'], TRUE)) {
			array_shift($words);
		}

		return implode(' ', $words);

	}

	/**
	 * Un motif qui porte au moins un mot, et pas seulement des numéros, des dates ou les mots dont la
	 * banque entoure une échéance de prêt (« 12345678901 12/10/26 INTERETS ») : seul un mot dit à
	 * quoi se rapporte l'opération.
	 */
	private static function isMotif(string $reference): bool {

		$words = explode(' ', mb_strtolower($reference));

		// Une suite de numéros où traîne un mot (« 99285 2 FELIX 992 ») est une référence de la banque
		if(count(array_filter($words, fn(string $word) => preg_match('/\d/u', $word) === 1)) * 2 > count($words)) {
			return FALSE;
		}

		foreach($words as $word) {

			$word = trim($word, '.,:;()-*/');

			if(
				preg_match('/^\p{L}{3,}$/u', $word) and
				in_array($word, [...self::NATURE_LINKS, ...self::NAME_STOP, ...self::MOTIF_WORDS, ...self::EMPTY_WORDS, ...self::LEGAL_FORMS], TRUE) === FALSE
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/** Un numéro de facture (« FA-2026-420 », « F2026-0012 », « Facture N°26273 ») dit aussi ce que l'opération paie. */
	private static function isInvoice(string $reference): bool {
		return preg_match('/^(?:fa|f|fact|facture)\b.*\d|^(?:fa|f)[-\d]|\b\d{4}-fa-\d/iu', $reference) === 1;
	}

	/** Une date de six chiffres (« 231026 »), ou de quatre (« 1710 »), écrite comme une date. */
	private static function formatDate(string $word): string {
		return preg_replace(
			['/^(\d{2})(\d{2})(\d{2})$/', '/^(0[1-9]|[12]\d|3[01])(0[1-9]|1[0-2])$/'],
			['$1/$2/$3', '$1/$2'],
			$word
		);
	}

	/** @return string[] Les mots d'un nom, en minuscules et sans ponctuation */
	private static function words(string $text): array {
		return array_values(array_filter(array_map(self::lower(...), explode(' ', $text)), fn(string $word) => $word !== ''));
	}

	private static function lower(string $word): string {
		return trim(mb_strtolower($word), '.,:;');
	}

	private static function normalize(string $text): string {
		return trim(preg_replace('/\s+/u', ' ', $text));
	}

	private static function contains(string $haystack, string $needle): bool {
		return str_contains(mb_strtolower($haystack), mb_strtolower($needle));
	}

	private static function isLowerFirst(string $word): bool {
		$first = mb_substr($word, 0, 1);
		return $first !== mb_strtoupper($first);
	}

	private static function isUpperFirst(string $word): bool {
		$first = mb_substr($word, 0, 1);
		return $first !== mb_strtolower($first);
	}

	/**
	 * Une majuscule à chaque mot, après une espace, une apostrophe ou un trait d'union : la banque écrit
	 * tantôt en capitales, tantôt en minuscules, et le titre doit se lire pareil d'une ligne à l'autre.
	 * Un mot qui porte un chiffre est une référence et un mot fait de lettres pointées un sigle : ils
	 * s'écrivent en capitales (« FA-2026-425 », « S.A.S. »), une référence ne se lisant pas « Fa-2026-425 ».
	 */
	private static function capitalize(string $text): string {

		return implode(' ', array_map(
			fn(string $word) => preg_match('/\d|^(?:\p{L}\.)+$/u', $word) ?
				mb_strtoupper($word) :
				preg_replace_callback('/(^|[\'-])(\p{Ll})/u', fn(array $match) => $match[1].mb_strtoupper($match[2]), mb_strtolower($word)),
			explode(' ', $text)
		));

	}

}
?>
