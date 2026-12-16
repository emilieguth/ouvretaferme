<?php
namespace proof;

/**
 * Ce qu'un justificatif lu permet de reconnaître sans rien créer (lot 2, L2b) :
 * - son tiers, par le SIREN lu, puis par le numéro de TVA lu, puis par le nom (R-09, D4) ;
 * - le justificatif plus ancien dont il est le doublon, même tiers et même facture, ou, quel que soit le
 *   vendeur lu, même numéro, même date et même TTC (CL-26, D2, R-50), ou reçu dans le même e-mail au même
 *   numéro, le même numéro ne valant jamais face à une autre date ou un autre TTC ;
 * - la facture électronique reçue qui porte la même facture (R-06, CL-27).
 *
 * Le tiers ne se reconnaît qu'à l'écriture d'un nom lu : à la lecture (`ReadLib::write()`), ou quand un
 * libellé confirme le nom resté douteux (`ReadLib::confirmThirdPartyName()`), et pour les bulletins lus avant
 * la reconnaissance du salarié par son nom de personne, par leur reprise (`recognizePayslips()`). Le doublon
 * et la facture se recalculent à chaque écriture de ce dont ils dépendent (`ProofLib::update()`), et dans
 * l'autre sens, à l'arrivée d'une facture reçue, par la tâche `proof.match` (D5). Une paire gardée par
 * « Garder les deux » (`Distinct`) n'est plus jamais signalée.
 */
class MatchLib {

	const TREAT = 'proof.match';

	const THIRD_PARTIES = 'proof.third-parties';

	/** Les propriétés dont dépendent le doublon et la facture : en écrire une les recalcule. */
	const PROPERTIES = ['status', 'nature', 'direction', 'thirdParty', 'thirdPartyName', 'numberKey', 'date', 'amount', 'siren', 'email'];

	/** Les natures dont le numéro ne désigne pas la pièce (`getNumberKeyCompared()`). */
	const NATURES_NUMBER_IGNORED = [Proof::TAX_PAYMENT, Proof::REMINDER];

	/**
	 * Le tiers d'un justificatif lu, jamais créé. Le SIREN est celui dont on est sûr (`Proof::getSiren()`) :
	 * lu à clé juste ou tiré d'un numéro de TVA français à clé juste, un SIREN mal lu valant non lu.
	 *
	 * Un SIREN cherche d'abord les tiers qui le portent, et le nom ne départage alors qu'eux. Sans SIREN, ou
	 * sans tiers qui le porte, le numéro de TVA lu reconnaît le seul tiers qui le porte : c'est le seul
	 * identifiant d'un fournisseur étranger, dont le numéro d'entreprise n'est pas un SIREN. Le numéro de
	 * TVA de la structure n'en est jamais un : lu à la place de celui du tiers, il désigne l'acheteur ou le
	 * vendeur lui-même, et se passe. Puis le SIREN reconnaît le tiers des autres justificatifs du même
	 * SIREN, la plupart des tiers n'en portant aucun : un nom mal lu ne l'emporte pas sur eux. À défaut, le
	 * nom se cherche parmi tous les tiers quand aucun SIREN n'est sûr, puisqu'aucun ne peut alors le
	 * contredire, et parmi les seuls tiers sans SIREN sinon : un tiers dont le SIREN diffère n'est jamais
	 * reconnu (D4).
	 */
	public static function getThirdParty(Proof $eProof, \structure\Structure $eStructure): \thirdParty\ThirdParty {

		$eProof->expects(['id', 'nature', 'thirdPartyName', 'thirdPartyNameDoubtful', 'siren', 'vatNumber']);

		$vatNumberStructure = self::getVatNumberStructure($eStructure);

		$siren = self::getSirenOfThirdParty($eProof, $vatNumberStructure);

		if($siren !== NULL) {

			$cThirdParty = \thirdParty\ThirdPartyLib::getBySiren($siren);

			if($cThirdParty->count() === 1) {
				return $cThirdParty->first();
			}

			if($cThirdParty->count() > 1) {
				return self::getBestByName($cThirdParty, $eProof['thirdPartyName']);
			}

		}

		$vatNumber = self::getVatNumberOfThirdParty($eProof, $vatNumberStructure);

		if($vatNumber !== NULL) {

			$cThirdParty = self::getByVatNumber($vatNumber, $siren);

			if($cThirdParty->count() === 1) {
				return $cThirdParty->first();
			}

		}

		if($siren !== NULL) {

			$eThirdParty = self::getByProofs($eProof, $siren);

			if($eThirdParty->notEmpty()) {
				return $eThirdParty;
			}

		}

		$cThirdParty = ($siren === NULL) ?
			\thirdParty\ThirdPartyLib::getAll(new \Search()) :
			\thirdParty\ThirdPartyLib::getWithoutSiren();

		$eThirdParty = self::getBestByName($cThirdParty, $eProof['thirdPartyName']);

		// Le salarié d'un bulletin se reconnaît aussi au nom de personne collé ou civilité devant : ces formes
		// n'ont aucun mot commun avec le tiers, et le score ne les voit pas. Le nom resté douteux y suffit, une
		// égalité exacte avec le nom d'un seul tiers de la structure attestant la lecture mieux qu'un libellé ;
		// les autres natures n'en reçoivent qu'une proposition (`ProofLib::getThirdPartyRetained()`), décidé le
		// 2026-12-12
		if($eThirdParty->empty() and $eProof['nature'] === Proof::PAYSLIP) {
			$eThirdParty = self::getByPersonName($cThirdParty, $eProof['thirdPartyName'] ?? $eProof['thirdPartyNameDoubtful']);
		}

		return $eThirdParty;

	}

	/**
	 * Les bulletins de paie actifs sans tiers que la règle de la lecture reconnaît aujourd'hui sur le nom déjà
	 * lu (`getThirdParty()`), sans relecture : ceux lus avant la reconnaissance du salarié par son nom de
	 * personne, le 12/12, qui ne recevaient qu'une proposition (`ProofLib::getThirdPartyRetained()`). Un tiers
	 * retiré à la main ne se repose pas, ni ce que la fiche refuse de corriger. Avec `$write`, le tiers s'écrit
	 * comme à la lecture, par `ProofLib::update()`, qui relance les propositions. La reprise du 12/12 et ses
	 * contrôles l'appellent (`migration/2026-12-12-justificatifs-bulletins-tiers.md`). Rend le nombre de
	 * bulletins reconnus.
	 */
	public static function recognizePayslips(\structure\Structure $eStructure, bool $write): int {

		$cProof = Proof::model()
			->select(Proof::getSelection())
			->whereStatus(Proof::ACTIVE)
			->whereNature(Proof::PAYSLIP)
			->whereThirdParty(NULL)
			->whereEdited('NOT LIKE', Proof::THIRD_PARTY)
			->where('thirdPartyName IS NOT NULL OR thirdPartyNameDoubtful IS NOT NULL')
			->getCollection();

		ProofLib::fillLinks($cProof);

		$recognized = 0;

		foreach($cProof as $eProof) {

			// Ce que la fiche refuse de corriger, un exercice clos par exemple, ne se corrige pas d'office
			if($eProof->acceptCorrectProperty('thirdParty') === FALSE) {
				continue;
			}

			$eThirdParty = self::getThirdParty($eProof, $eStructure);

			if($eThirdParty->empty()) {
				continue;
			}

			$recognized++;

			if($write) {
				$eProof['thirdParty'] = $eThirdParty;
				ProofLib::update($eProof, ['thirdParty']);
			}

		}

		return $recognized;

	}

	/**
	 * Le seul tiers dont le nom est celui de la personne lue, mots collés dans un ordre ou dans l'autre, sans
	 * civilité ni casse (`isPersonName()`). Deux tiers ou plus : aucun, rien ne les départage.
	 */
	public static function getByPersonName(\Collection $cThirdParty, ?string $name): \thirdParty\ThirdParty {

		if($name === NULL) {
			return new \thirdParty\ThirdParty();
		}

		$cThirdPartyNamed = $cThirdParty->find(fn(\thirdParty\ThirdParty $eThirdParty) => self::isPersonName($eThirdParty['name'], $name));

		return ($cThirdPartyNamed->count() === 1) ? $cThirdPartyNamed->first() : new \thirdParty\ThirdParty();

	}

	/**
	 * Le nom lu désigne-t-il la personne de ce tiers ? Une lecture colle souvent la civilité, le prénom et le
	 * nom en un mot (« MmeLUCIEBERTRAND ») ou les inverse. Le tiers doit compter deux mots au moins, un
	 * nom d'un mot ne désignant pas une personne ; ses mots se collent dans leur ordre et dans l'ordre
	 * inverse, ceux du nom lu dans le leur, avec et sans civilité de tête. Une civilité collée au mot qui
	 * suit ne se retire qu'à trois lettres ou plus : « m » et « mr » mangeraient l'initiale d'un nom.
	 */
	private static function isPersonName(string $thirdPartyName, string $name): bool {

		$civilities = ReadLib::CIVILITIES;

		$wordsThirdParty = array_values(array_diff(\thirdParty\ThirdPartyLib::normalizeName($thirdPartyName), $civilities));

		if(count($wordsThirdParty) < 2) {
			return FALSE;
		}

		$keysThirdParty = [implode('', $wordsThirdParty), implode('', array_reverse($wordsThirdParty))];

		$name = implode('', array_diff(\thirdParty\ThirdPartyLib::normalizeName($name), $civilities));
		$keys = [$name];

		foreach($civilities as $civility) {
			if(strlen($civility) >= 3 and str_starts_with($name, $civility) and strlen($name) > strlen($civility)) {
				$keys[] = substr($name, strlen($civility));
			}
		}

		return (array_intersect($keys, $keysThirdParty) !== []);

	}

	/**
	 * Un tiers que les écritures désignent, contredit par ce que la pièce identifie (D4) : le SIREN sûr du
	 * justificatif est autre que celui du tiers, ou un autre tiers le porte ; le numéro de TVA lu est autre
	 * que celui du tiers. Un SIREN ou un numéro de TVA qui est celui de la structure ne contredit rien,
	 * comme il ne reconnaît rien (`getThirdParty()`).
	 */
	public static function isThirdPartyContradicted(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, \structure\Structure $eStructure): bool {

		$eProof->expects(['siren', 'vatNumber']);
		$eThirdParty->expects(['id', 'siren', 'siret', 'vatNumber']);

		$vatNumberStructure = self::getVatNumberStructure($eStructure);

		$siren = self::getSirenOfThirdParty($eProof, $vatNumberStructure);

		if($siren !== NULL) {

			if($eThirdParty->getSiren() !== NULL and $eThirdParty->getSiren() !== $siren) {
				return TRUE;
			}

			if(\thirdParty\ThirdPartyLib::getBySiren($siren)->find(fn(\thirdParty\ThirdParty $eThirdPartySiren) => $eThirdPartySiren->is($eThirdParty) === FALSE)->notEmpty()) {
				return TRUE;
			}

		}

		$vatNumber = self::getVatNumberOfThirdParty($eProof, $vatNumberStructure);
		$vatNumberThirdParty = ReadLib::getVatNumber($eThirdParty['vatNumber']);

		return (
			$vatNumber !== NULL and
			$vatNumberThirdParty !== NULL and
			$vatNumberThirdParty !== $vatNumber
		);

	}

	private static function getVatNumberStructure(\structure\Structure $eStructure): ?string {

		return ReadLib::getVatNumber($eStructure->conf()['vatNumber']);

	}

	/**
	 * Un SIREN saisi qui est celui de la structure ne désigne aucun tiers, pas plus que lu
	 * (`getSirenOfThirdParty()`) : « Corriger le justificatif » ne le cherche pas parmi les tiers.
	 */
	public static function isSirenOfStructure(string $siren, \structure\Structure $eStructure): bool {

		return ReadLib::getVatNumberBySiren($siren) === self::getVatNumberStructure($eStructure);

	}

	/** Le SIREN sûr du justificatif, sauf celui de la structure : il ne désigne pas plus le tiers que son numéro de TVA. */
	private static function getSirenOfThirdParty(Proof $eProof, ?string $vatNumberStructure): ?string {

		$siren = $eProof->getSiren();

		if($siren !== NULL and ReadLib::getVatNumberBySiren($siren) === $vatNumberStructure) {
			return NULL;
		}

		return $siren;

	}

	/** Le numéro de TVA lu, sauf celui de la structure, lu à la place de celui du tiers. */
	private static function getVatNumberOfThirdParty(Proof $eProof, ?string $vatNumberStructure): ?string {

		if($eProof['vatNumber'] === $vatNumberStructure) {
			return NULL;
		}

		return $eProof['vatNumber'];

	}

	/**
	 * Le tiers des autres justificatifs actifs du même SIREN, lu ou tiré de leur numéro de TVA. Seul un
	 * tiers sans SIREN ni SIRET compte : celui qui porte ce SIREN a été reconnu avant, et un autre SIREN
	 * l'écarte (D4). Un tiers choisi à la main l'emporte sur ceux que la lecture a reconnus, puis le plus
	 * fréquent l'emporte ; une égalité n'en rend aucun.
	 */
	private static function getByProofs(Proof $eProof, string $siren): \thirdParty\ThirdParty {

		$vatNumber = ReadLib::getVatNumberBySiren($siren);

		$cProof = Proof::model()
			->select([
				'siren', 'vatNumber', 'edited',
				'thirdParty' => ['siren', 'siret']
			])
			->whereStatus(Proof::ACTIVE)
			->whereId('!=', $eProof['id'])
			->whereThirdParty('!=', NULL)
			->or(
				fn() => $this->whereSiren($siren),
				fn() => $this->whereVatNumber($vatNumber),
			)
			->getCollection();

		$thirdParties = [];
		$thirdPartiesEdited = [];

		foreach($cProof as $eProofOther) {

			if(
				$eProofOther->getSiren() !== $siren or
				$eProofOther['thirdParty']->getSiren() !== NULL
			) {
				continue;
			}

			$thirdParties[] = $eProofOther['thirdParty']['id'];

			if($eProofOther['edited']->value(Proof::THIRD_PARTY)) {
				$thirdPartiesEdited[] = $eProofOther['thirdParty']['id'];
			}

		}

		$counts = array_count_values(($thirdPartiesEdited !== []) ? $thirdPartiesEdited : $thirdParties);

		if($counts === []) {
			return new \thirdParty\ThirdParty();
		}

		arsort($counts);

		[$countFirst, $countSecond] = array_pad(array_values($counts), 2, 0);

		if($countFirst === $countSecond) {
			return new \thirdParty\ThirdParty();
		}

		return \thirdParty\ThirdPartyLib::getById(array_key_first($counts));

	}

	/**
	 * Les tiers dont le numéro de TVA, lu comme celui du justificatif, est celui lu. Le numéro se compare
	 * normalisé et non en SQL, la fiche le gardant tel qu'il a été saisi (« FR 39 356 000 000 »). Un tiers
	 * dont le SIREN diffère de celui lu reste écarté (D4), et un numéro français porte le sien dans ses
	 * neuf derniers chiffres : une fiche dont le numéro de TVA contredit le SIREN n'est pas reconnue par lui.
	 */
	private static function getByVatNumber(string $vatNumber, ?string $siren): \Collection {

		if($siren === NULL and preg_match('/^FR[0-9A-Z]{2}([0-9]{9})$/', $vatNumber, $match) === 1) {
			$siren = $match[1];
		}

		return \thirdParty\ThirdPartyLib::getWithVatNumber()->find(fn(\thirdParty\ThirdParty $eThirdParty) => (
			ReadLib::getVatNumber($eThirdParty['vatNumber']) === $vatNumber and
			($siren === NULL or $eThirdParty['siren'] === NULL or $eThirdParty['siren'] === $siren)
		));

	}

	/** Le tiers dont le nom ressemble le plus au nom lu, au-dessus du seuil ; une égalité n'en rend aucun. */
	private static function getBestByName(\Collection $cThirdParty, ?string $name): \thirdParty\ThirdParty {

		if($name === NULL) {
			return new \thirdParty\ThirdParty();
		}

		$eThirdPartyBest = new \thirdParty\ThirdParty();
		$scoreBest = 0;
		$isTied = FALSE;

		foreach($cThirdParty as $eThirdParty) {

			$score = \thirdParty\ThirdPartyLib::scoreNameMatch($eThirdParty['name'], $name, ProofSetting::THIRD_PARTY_RATIO);

			if($score === 0.0) {
				continue;
			}

			if($score > $scoreBest) {
				$eThirdPartyBest = $eThirdParty;
				$scoreBest = $score;
				$isTied = FALSE;
			} else if($score === $scoreBest) {
				$isTied = TRUE;
			}

		}

		return $isTied ? new \thirdParty\ThirdParty() : $eThirdPartyBest;

	}

	/**
	 * Pose le doublon et la facture d'un justificatif qui va s'écrire avec `$properties`. Ce qu'il ne porte
	 * pas encore se lit en base : `restore()` n'écrit que `status` et `deletedAt`, la lecture n'écrit pas le statut.
	 */
	public static function prepare(Proof $eProof, array $properties): void {

		$eProof->expects(['id']);

		$eProofCurrent = Proof::model()
			->select(self::PROPERTIES)
			->whereId($eProof)
			->get();

		$eProofMatch = new Proof(['id' => $eProof['id']]);

		foreach(self::PROPERTIES as $property) {
			$eProofMatch[$property] = in_array($property, $properties, TRUE) ? $eProof[$property] : $eProofCurrent[$property];
		}

		self::match($eProofMatch);

		$eProof['duplicateOf'] = $eProofMatch['duplicateOf'];
		$eProof['invoicing'] = $eProofMatch['invoicing'];

	}

	/**
	 * Calcule le doublon et la facture d'un justificatif. Hors ACTIVE, il n'en a plus : écarté ou à la
	 * corbeille, il ne se propose plus à l'écart, et les retrouve s'il en sort. Un autre document garde son
	 * doublon, mais ne se compare pas aux factures reçues (`Proof::isOther()`), pas plus qu'un mouvement
	 * d'espèces, un avis de versement, un appel de cotisations sociales, un échéancier, un paiement d'impôt, une
	 * relance, un relevé de versements, un bulletin de paie ou un relevé bancaire, qu'aucune facture ne porte (`Proof::isCashMovement()`,
	 * `Proof::isPaymentNotice()`, `Proof::isSocialContribution()`, `Proof::isPaymentSchedule()`,
	 * `Proof::isTaxPayment()`, `Proof::isReminder()`, `Proof::isPayoutStatement()`, `Proof::isPayslip()`, `Proof::isBankStatement()`) : une relance porte le numéro de la facture qu'elle réclame, sans en être une.
	 */
	public static function match(Proof $eProof): void {

		$eProof->expects(self::PROPERTIES);

		if($eProof['status'] !== Proof::ACTIVE) {
			$eProof['duplicateOf'] = new Proof();
			$eProof['invoicing'] = new \invoicing\Invoicing();
			return;
		}

		$eProof['duplicateOf'] = self::getDuplicateOf($eProof);

		if($eProof->isOther() or $eProof->isCashMovement() or $eProof->isPaymentNotice() or $eProof->isSocialContribution() or $eProof->isPaymentSchedule() or $eProof->isTaxPayment() or $eProof->isReminder() or $eProof->isPayoutStatement() or $eProof->isPayslip() or $eProof->isBankStatement()) {
			$eProof['invoicing'] = new \invoicing\Invoicing();
			return;
		}

		$sellers = self::getSellers($eProof);

		$eProof['invoicing'] = self::getInvoicing(
			$eProof,
			$sellers,
			self::getInvoicingCandidates($sellers),
			self::getInvoicingDistinct([$eProof['id']])[$eProof['id']] ?? []
		);

	}

	/**
	 * Des tiers créés se posent sur les justificatifs déjà lus que la lecture leur aurait rendus s'ils
	 * avaient existé (R-61b) : actifs, sans tiers, et dont l'utilisateur n'a pas retiré le tiers. La lecture
	 * rejouée décide, pour ne rapprocher ni plus ni moins qu'elle ; le nom lu ou le SIREN, comparés à ces
	 * seuls tiers, écartent d'abord ceux qu'elle ne pourrait pas leur rendre, sans relire tous les tiers
	 * pour eux. Le SIREN compte autant que le nom : un tiers créé sous le nom de l'annuaire ne ressemble
	 * pas forcément au nom lu. Un import en crée des milliers d'un coup : les justificatifs se lisent une
	 * fois pour tous.
	 */
	public static function matchCreatedThirdParties(\Collection $cThirdParty): void {

		// Relus pour leur SIREN et leur SIRET, que les chemins de création ne posent pas tous
		$cThirdParty = \thirdParty\ThirdParty::model()
			->select(['id', 'name', 'siren', 'siret'])
			->whereId('IN', $cThirdParty)
			->getCollection();

		$names = [];
		$sirens = [];

		foreach($cThirdParty as $eThirdParty) {

			$names[$eThirdParty['id']] = $eThirdParty['name'];

			if($eThirdParty->getSiren() !== NULL) {
				$sirens[] = $eThirdParty->getSiren();
			}

		}

		$cProof = Proof::model()
			->select(['id', 'thirdPartyName', 'siren', 'vatNumber', 'edited'])
			->whereStatus(Proof::ACTIVE)
			->whereThirdParty(NULL)
			->or(
				fn() => $this->whereThirdPartyName('!=', NULL),
				fn() => $this->whereSiren('!=', NULL),
				fn() => $this->whereVatNumber('!=', NULL),
			)
			->getCollection()
			->find(fn(Proof $eProof) => (
				$eProof['edited']->value(Proof::THIRD_PARTY) === FALSE and (
					in_array($eProof->getSiren(), $sirens, TRUE) or (
						$eProof['thirdPartyName'] !== NULL and
						array_any($names, fn(string $name) => \thirdParty\ThirdPartyLib::scoreNameMatch($name, $eProof['thirdPartyName'], ProofSetting::THIRD_PARTY_RATIO) > 0.0)
					)
				)
			));

		if($cProof->empty()) {
			return;
		}

		// Ce que la fiche refuse de corriger, un exercice clos par exemple, ne se corrige pas d'office
		$cProof = Proof::model()
			->select(Proof::getSelection())
			->whereId('IN', $cProof)
			->getCollection();

		ProofLib::fillLinks($cProof);

		$eStructure = \structure\Structure::getConnected();

		foreach($cProof as $eProof) {

			if($eProof->acceptCorrectProperty('thirdParty') === FALSE) {
				continue;
			}

			$eThirdPartyRead = self::getThirdParty($eProof, $eStructure);

			if($eThirdPartyRead->notEmpty() and array_key_exists($eThirdPartyRead['id'], $names)) {

				$eProof['thirdParty'] = $eThirdPartyRead;

				ProofLib::update($eProof, ['thirdParty']);

			}

		}

	}

	/**
	 * Un import de tiers rapproche ses créations par la file : la comparaison de chaque nom lu à chacun
	 * des tiers créés coûte 8 s pour 2 000 tiers et 500 justificatifs, que la réponse n'a pas à attendre.
	 * La tâche porte son premier tiers en élément, pour que deux imports ne se fondent pas en une demande.
	 */
	public static function pushCreatedThirdParties(\structure\Structure $eStructure, \Collection $cThirdParty): void {

		$thirdParties = $cThirdParty->getIds();

		\queue\QueueLib::push($eStructure['id'], self::THIRD_PARTIES, min($thirdParties), ['thirdParties' => $thirdParties]);

	}

	public static function matchCreatedThirdPartiesByTask(\queue\Task $eTask): void {

		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		// Ouverte avant ses fonctionnalités : la file sert ses tâches dans un seul processus, où la structure de la
		// tâche précédente ne borne pas la lecture de celle-ci
		\structure\StructureLib::connectDatabase($eStructure);

		if($eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			return;
		}

		$cThirdParty = \thirdParty\ThirdParty::model()
			->select('id')
			->whereId('IN', $eTask['payload']['thirdParties'])
			->getCollection();

		if($cThirdParty->notEmpty()) {
			self::matchCreatedThirdParties($cThirdParty);
		}

	}

	/**
	 * Recalcule les justificatifs que l'écriture de `$eProof` a pu rendre doublons ou cesser de l'être :
	 * ceux qui le désignaient, et ceux qui sont venus après lui et en sont les doublons. Un justificatif
	 * retiré de la base ne laisse que les premiers.
	 */
	public static function matchRelated(Proof $eProof): void {

		$eProofCurrent = Proof::model()
			->select(self::PROPERTIES)
			->whereId($eProof)
			->get();

		$isComparable = (
			$eProofCurrent->notEmpty() and
			self::isComparable($eProofCurrent)
		);

		// or() appelle ses branches dans la portée du modèle, où self ne désigne plus cette classe : le
		// prédicat s'y passe par une closure créée ici
		$whereSame = fn(ProofModel $mProof) => self::whereSame($mProof, $eProofCurrent);

		$cProof = Proof::model()
			->select(array_merge(['id'], self::PROPERTIES))
			->or(
				fn() => $this->whereDuplicateOf($eProof['id']),
				fn() => $whereSame($this)
					->whereStatus(Proof::ACTIVE)
					->whereId('>', $eProof['id']),
				if: $isComparable
			)
			->whereDuplicateOf($eProof['id'], if: $isComparable === FALSE)
			->getCollection();

		foreach($cProof as $eProofRelated) {

			self::match($eProofRelated);

			ProofLib::update($eProofRelated, ['duplicateOf', 'invoicing']);

		}

	}

	/**
	 * Les justificatifs actifs déjà en base sans doublon qui en ont un par la règle en vigueur (`whereSame()`),
	 * dont celle du numéro, de la date et du TTC quel que soit le vendeur lu (`whereSameInvoice()`) : le doublon
	 * ne se recalcule qu'à l'écriture d'une propriété dont il dépend, et ceux-là ont été lus avant la règle. Rend
	 * leur nombre, et avec `$write` marque tout doublon que la règle trouve, sans toucher à la facture que
	 * `match()` recalculerait aussi. Il n'en retire aucun.
	 */
	public static function matchDuplicatesByInvoice(bool $write): int {

		// Les branches de or() s'appellent dans la portée du modèle, où self ne désigne plus cette classe
		$naturesNumberIgnored = self::NATURES_NUMBER_IGNORED;

		$cProof = Proof::model()
			->select(array_merge(['id'], self::PROPERTIES))
			->whereStatus(Proof::ACTIVE)
			->whereDuplicateOf(NULL)
			->whereNumberKey('!=', NULL)
			->whereDate('!=', NULL)
			->whereAmount('!=', NULL)
			->or(
				fn() => $this->whereNature(NULL),
				fn() => $this->whereNature('NOT IN', $naturesNumberIgnored),
			)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$count = 0;

		foreach($cProof as $eProof) {

			$eProofOriginal = self::getDuplicateOf($eProof);

			if($eProofOriginal->empty()) {
				continue;
			}

			$count++;

			if($write) {
				$eProof['duplicateOf'] = $eProofOriginal;
				ProofLib::update($eProof, ['duplicateOf']);
			}

		}

		return $count;

	}

	/**
	 * Les justificatifs déjà en base dont le doublon ne tient qu'à l'e-mail qui les a apportés et au numéro
	 * (`whereSameEmail()`) : le doublon ne se recalcule qu'à l'écriture d'une propriété dont il dépend, et
	 * ceux-là ont été lus avant la règle. Rend leur nombre, et avec `$write` écrit leur doublon, sans toucher
	 * à la facture que `match()` recalculerait aussi.
	 */
	public static function matchDuplicatesByEmail(bool $write): int {

		// Les branches de or() s'appellent dans la portée du modèle, où self ne désigne plus cette classe
		$naturesNumberIgnored = self::NATURES_NUMBER_IGNORED;

		$cProof = Proof::model()
			->select(array_merge(['id'], self::PROPERTIES))
			->whereStatus(Proof::ACTIVE)
			->whereDuplicateOf(NULL)
			->whereEmail('!=', NULL)
			->whereNumberKey('!=', NULL)
			->or(
				fn() => $this->whereNature(NULL),
				fn() => $this->whereNature('NOT IN', $naturesNumberIgnored),
			)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$count = 0;

		foreach($cProof as $eProof) {

			$eProofOriginal = self::getDuplicateOf($eProof);

			if($eProofOriginal->empty()) {
				continue;
			}

			$count++;

			if($write) {
				$eProof['duplicateOf'] = $eProofOriginal;
				ProofLib::update($eProof, ['duplicateOf']);
			}

		}

		return $count;

	}

	/**
	 * Les justificatifs actifs déjà marqués doublons, recalculés par la règle en vigueur : le doublon ne se
	 * recalcule qu'à l'écriture d'une propriété dont il dépend, et ceux-là ont pu être marqués avant qu'une
	 * autre date ou un autre TTC écartent le même numéro (`whereNoOtherDateNorAmount()`). Rend le nombre de
	 * ceux dont le doublon change, retiré ou reporté sur un autre justificatif plus ancien, et avec `$write`
	 * l'écrit, sans toucher à la facture que `match()` recalculerait aussi. Une paire gardée par « Garder les
	 * deux » n'a pas de doublon : elle ne se lit pas, et `getDuplicateOf()` ne la rend jamais.
	 */
	public static function matchDuplicatesMarked(bool $write): int {

		$cProof = Proof::model()
			->select(array_merge(['id', 'duplicateOf'], self::PROPERTIES))
			->whereStatus(Proof::ACTIVE)
			->whereDuplicateOf('!=', NULL)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$count = 0;

		foreach($cProof as $eProof) {

			$eProofOriginal = self::getDuplicateOf($eProof);

			if($eProofOriginal->notEmpty() and $eProofOriginal->is($eProof['duplicateOf'])) {
				continue;
			}

			$count++;

			if($write) {
				$eProof['duplicateOf'] = $eProofOriginal;
				ProofLib::update($eProof, ['duplicateOf']);
			}

		}

		return $count;

	}

	/** Le plus ancien justificatif actif dont celui-ci est le doublon, hors paire gardée. */
	private static function getDuplicateOf(Proof $eProof): Proof {

		if(self::isComparable($eProof) === FALSE) {
			return new Proof();
		}

		$excluded = self::getDistinct($eProof);

		return self::whereSame(Proof::model(), $eProof)
			->select('id')
			->whereStatus(Proof::ACTIVE)
			->whereId('<', $eProof['id'])
			->whereId('NOT IN', $excluded, if: $excluded !== [])
			->sort(['id' => SORT_ASC])
			->get();

	}

	/**
	 * Un justificatif se compare par son vendeur (`isComparableBySeller()`), par sa facture
	 * (`isComparableByInvoice()`) ou par l'e-mail qui l'a apporté (`isComparableByEmail()`).
	 */
	private static function isComparable(Proof $eProof): bool {
		return (self::isComparableBySeller($eProof) or self::isComparableByInvoice($eProof) or self::isComparableByEmail($eProof));
	}

	/**
	 * Avec de quoi désigner son tiers, reconnu ou lu, et sa facture, par son numéro ou par sa date et son
	 * TTC. Deux justificatifs sans tiers ni nom, venus de deux e-mails ou déposés, ne sont jamais doublons
	 * par le seul numéro : rien ne dit qu'ils viennent du même vendeur.
	 */
	private static function isComparableBySeller(Proof $eProof): bool {

		return (
			($eProof['thirdParty']->notEmpty() or $eProof['thirdPartyName'] !== NULL) and
			(self::getNumberKeyCompared($eProof) !== NULL or ($eProof['date'] !== NULL and $eProof['amount'] !== NULL))
		);

	}

	/**
	 * Reçu par e-mail, avec un numéro qui désigne la pièce. Un vendeur envoie souvent la facture et son reçu
	 * dans le même e-mail, sous le même numéro, et le nom lu reste douteux quand rien ne le confirme :
	 * l'e-mail tient lieu du vendeur (décidé le 2026-12-11).
	 */
	private static function isComparableByEmail(Proof $eProof): bool {
		return ($eProof['email']->notEmpty() and self::getNumberKeyCompared($eProof) !== NULL);
	}

	/**
	 * Avec un numéro qui désigne la pièce, une date et un TTC : les trois ensemble désignent la facture
	 * sans le vendeur, que la lecture peut nommer autrement ou ne pas lire (décidé le 2026-12-13).
	 */
	private static function isComparableByInvoice(Proof $eProof): bool {

		return (
			self::getNumberKeyCompared($eProof) !== NULL and
			$eProof['date'] !== NULL and
			$eProof['amount'] !== NULL
		);

	}

	/**
	 * Le numéro par lequel deux justificatifs se disent la même pièce. Celui d'un paiement d'impôt est la
	 * référence de la déclaration, un code de formulaire que reprend chaque année et chaque acompte du même
	 * régime (`Proof::isTaxPayment()`) : il ne désigne aucune pièce, et le paiement se compare par sa date et
	 * son montant. Celui d'une relance est le numéro de la facture qu'elle réclame (`Proof::isReminder()`),
	 * que portent aussi la facture et chaque rappel suivant : il ne la désigne pas non plus.
	 */
	private static function getNumberKeyCompared(Proof $eProof): ?string {
		return in_array($eProof['nature'], self::NATURES_NUMBER_IGNORED, TRUE) ? NULL : $eProof['numberKey'];
	}

	/**
	 * Les doublons de `$eProof` (R-50), dans les deux sens, `isComparable()` vrai. Le même tiers est le
	 * même tiers reconnu, ou, si l'un des deux n'en a pas, le même nom lu : la photo d'un ticket et son PDF
	 * n'ont souvent aucun tiers reconnu. La même facture est le même numéro normalisé, sans autre date ni autre
	 * TTC (`whereNoOtherDateNorAmount()`), ou, si l'un des deux n'a pas de numéro, la même date et le même TTC :
	 * un ticket photographié se lit souvent sans numéro. Chaque
	 * branche de repli exige le vide de l'autre côté, faute de quoi deux tiers reconnus différents, ou deux
	 * numéros différents, se rejoindraient par le nom ou par le montant. Le numéro d'un paiement d'impôt
	 * ou d'une relance compte pour vide, de ce côté comme de l'autre (`getNumberKeyCompared()`). Le nom se
	 * compare par la collation de la colonne, insensible à la casse.
	 *
	 * La même facture fait aussi le doublon sans le vendeur quand elle tient au numéro, à la date et au TTC
	 * ensemble (`whereSameInvoice()`) : un nom lu varie d'une pièce à l'autre pour le même vendeur (raison
	 * sociale, enseigne, sigle), un tiers reconnu ou un SIREN manquent souvent d'un côté, et trois valeurs
	 * lues qui concordent ne viennent pas de deux vendeurs.
	 *
	 * Le même e-mail et le même numéro font aussi le doublon, sans tiers ni nom ni autre date ni autre TTC
	 * (`whereSameEmail()`).
	 *
	 * Chaque branche n'entre que si elle s'applique à `$eProof` : un `or()` sans branche ne filtrerait rien,
	 * et `isComparable()` en garantit au moins une.
	 */
	private static function whereSame(ProofModel $mProof, Proof $eProof): ProofModel {

		// Les branches de or() s'appellent dans la portée du modèle, où self ne désigne plus cette classe
		$whereSameSeller = fn(ProofModel $mProof) => self::whereSameSeller($mProof, $eProof);
		$whereSameInvoice = fn(ProofModel $mProof) => self::whereSameInvoice($mProof, $eProof);
		$whereSameEmail = fn(ProofModel $mProof) => self::whereSameEmail($mProof, $eProof);

		$wheres = [];

		if(self::isComparableBySeller($eProof)) {
			$wheres[] = fn() => $whereSameSeller($this);
		}

		if(self::isComparableByInvoice($eProof)) {
			$wheres[] = fn() => $whereSameInvoice($this);
		}

		if(self::isComparableByEmail($eProof)) {
			$wheres[] = fn() => $whereSameEmail($this);
		}

		return $mProof->or(...$wheres);

	}

	/**
	 * Le même numéro dans le même e-mail, sans tiers sûr d'un côté. Deux tiers reconnus différents, ou deux
	 * noms confirmés différents, restent deux vendeurs, comme dans les autres branches : un e-mail transféré
	 * peut porter les factures de plusieurs. Le nom resté douteux (`thirdPartyNameDoubtful`) ne compte pas.
	 * Une autre date ou un autre TTC font deux pièces, comme par le vendeur (`whereNoOtherDateNorAmount()`).
	 * Le numéro d'un paiement d'impôt ou d'une relance ne désigne pas la pièce (`getNumberKeyCompared()`) :
	 * en face, ils ne s'y comparent pas.
	 */
	private static function whereSameEmail(ProofModel $mProof, Proof $eProof): ProofModel {

		// Les branches de or() s'appellent dans la portée du modèle, où self ne désigne plus cette classe
		$naturesNumberIgnored = self::NATURES_NUMBER_IGNORED;

		return self::whereNoOtherDateNorAmount($mProof, $eProof)
			->whereEmail($eProof['email'])
			->whereNumberKey(self::getNumberKeyCompared($eProof))
			->or(
				fn() => $this->whereNature(NULL),
				fn() => $this->whereNature('NOT IN', $naturesNumberIgnored),
			)
			->or(
				fn() => $this->whereThirdParty(NULL),
				fn() => $this->whereThirdParty($eProof['thirdParty']),
				if: $eProof['thirdParty']->notEmpty()
			)
			->or(
				fn() => $this->whereThirdPartyName(NULL),
				fn() => $this->whereThirdPartyName($eProof['thirdPartyName']),
				if: $eProof['thirdPartyName'] !== NULL
			);

	}

	/**
	 * Le même numéro, la même date et le même TTC, dans le même sens, sans égard au tiers reconnu ni au nom
	 * lu, qui peuvent différer ou manquer de part et d'autre (décidé le 2026-12-13, sur une facture lue sous
	 * un sigle d'un côté et sous la raison sociale de l'autre). Deux SIREN lus différents restent deux
	 * vendeurs ; un SIREN absent d'un côté ne contredit rien. Le numéro d'un paiement d'impôt ou d'une
	 * relance ne désigne pas la pièce (`getNumberKeyCompared()`) : en face, ils ne s'y comparent pas.
	 */
	private static function whereSameInvoice(ProofModel $mProof, Proof $eProof): ProofModel {

		// Les branches de or() s'appellent dans la portée du modèle, où self ne désigne plus cette classe
		$naturesNumberIgnored = self::NATURES_NUMBER_IGNORED;

		return $mProof
			->whereDirection($eProof['direction'])
			->whereNumberKey(self::getNumberKeyCompared($eProof))
			->or(
				fn() => $this->whereNature(NULL),
				fn() => $this->whereNature('NOT IN', $naturesNumberIgnored),
			)
			->whereDate($eProof['date'])
			->whereAmount($eProof['amount'])
			->or(
				fn() => $this->whereSiren(NULL),
				fn() => $this->whereSiren($eProof['siren']),
				if: $eProof['siren'] !== NULL
			);

	}

	/**
	 * Le même tiers, reconnu ou lu, et la même facture, par le numéro sans autre date ni autre TTC, ou par la
	 * date et le TTC (`whereSame()`).
	 */
	private static function whereSameSeller(ProofModel $mProof, Proof $eProof): ProofModel {

		$hasThirdParty = $eProof['thirdParty']->notEmpty();
		$hasThirdPartyName = ($eProof['thirdPartyName'] !== NULL);
		$numberKey = self::getNumberKeyCompared($eProof);
		$hasNumberKey = ($numberKey !== NULL);
		$hasDateAmount = ($eProof['date'] !== NULL and $eProof['amount'] !== NULL);

		// Les branches de or() s'appellent dans la portée du modèle, où self ne désigne plus cette classe
		$naturesNumberIgnored = self::NATURES_NUMBER_IGNORED;

		$whereNoOtherDateNorAmount = fn(ProofModel $mProof) => self::whereNoOtherDateNorAmount($mProof, $eProof);

		// Le numéro de l'autre justificatif est écarté de la même façon que celui-ci (`getNumberKeyCompared()`) :
		// un paiement d'impôt ou une relance en face ne se dit pas la même pièce par son numéro, et se compare
		// par la date et le montant comme un justificatif sans numéro
		$whereNumberKeyCompared = fn() => $whereNoOtherDateNorAmount($this)
			->whereNumberKey($numberKey)
			->or(
				fn() => $this->whereNature(NULL),
				fn() => $this->whereNature('NOT IN', $naturesNumberIgnored),
			);

		return $mProof
			->or(
				fn() => $this->whereThirdParty($eProof['thirdParty']),
				fn() => $this
					->whereThirdParty(NULL)
					->whereThirdPartyName($eProof['thirdPartyName']),
				if: ($hasThirdParty and $hasThirdPartyName)
			)
			->whereThirdParty($eProof['thirdParty'], if: ($hasThirdParty and $hasThirdPartyName === FALSE))
			->whereThirdPartyName($eProof['thirdPartyName'], if: $hasThirdParty === FALSE)
			->or(
				$whereNumberKeyCompared,
				fn() => $this
					->or(
						fn() => $this->whereNumberKey(NULL),
						fn() => $this->whereNature('IN', $naturesNumberIgnored),
					)
					->whereDate($eProof['date'])
					->whereAmount($eProof['amount']),
				if: ($hasNumberKey and $hasDateAmount)
			)
			->or($whereNumberKeyCompared, if: ($hasNumberKey and $hasDateAmount === FALSE))
			->whereDate($eProof['date'], if: $hasNumberKey === FALSE)
			->whereAmount($eProof['amount'], if: $hasNumberKey === FALSE);

	}

	/**
	 * Ni une autre date ni un autre TTC que ceux de `$eProof`, quand il les porte : le même numéro ne suffit
	 * pas, un ticket de caisse pouvant porter pour numéro celui de son terminal, que reprend chaque achat
	 * (décidé le 2026-12-12). Un côté sans date ou sans TTC ne contredit rien, d'un côté comme de l'autre :
	 * la règle reste la même dans les deux sens d'arrivée (`matchRelated()`).
	 */
	private static function whereNoOtherDateNorAmount(ProofModel $mProof, Proof $eProof): ProofModel {

		return $mProof
			->or(
				fn() => $this->whereDate(NULL),
				fn() => $this->whereDate($eProof['date']),
				if: $eProof['date'] !== NULL
			)
			->or(
				fn() => $this->whereAmount(NULL),
				fn() => $this->whereAmount($eProof['amount']),
				if: $eProof['amount'] !== NULL
			);

	}

	/** Les justificatifs gardés à côté de celui-ci, quelle que soit la colonne qui le porte. */
	private static function getDistinct(Proof $eProof): array {

		$ids = [];

		$cDistinct = Distinct::model()
			->select(['proof', 'other'])
			->whereSource(Distinct::PROOF)
			->or(
				fn() => $this->whereProof($eProof['id']),
				fn() => $this->whereOther($eProof['id']),
			)
			->getCollection();

		foreach($cDistinct as $eDistinct) {
			$ids[] = ($eDistinct['proof']->is($eProof)) ? $eDistinct['other']['id'] : $eDistinct['proof']['id'];
		}

		return $ids;

	}

	/**
	 * Les factures gardées à côté de chaque justificatif, `[id du justificatif => [id de facture…]]`.
	 *
	 * @param int[] $proofs
	 */
	private static function getInvoicingDistinct(array $proofs): array {

		$excluded = [];

		$cDistinct = Distinct::model()
			->select(['proof', 'invoicing'])
			->whereSource(Distinct::INVOICING)
			->whereProof('IN', $proofs)
			->getCollection();

		foreach($cDistinct as $eDistinct) {
			$excluded[$eDistinct['proof']['id']][] = $eDistinct['invoicing']['id'];
		}

		return $excluded;

	}

	/**
	 * Les vendeurs dont une facture reçue peut porter ce justificatif : les tiers du SIREN lu, à défaut le
	 * tiers du justificatif. `$cache` garde les tiers d'un SIREN pour la tâche, qui en lit plusieurs.
	 *
	 * @return int[]
	 */
	private static function getSellers(Proof $eProof, array &$cache = []): array {

		if($eProof['numberKey'] === NULL) {
			return [];
		}

		if($eProof['siren'] !== NULL) {

			$cache[$eProof['siren']] ??= \thirdParty\ThirdPartyLib::getBySiren($eProof['siren'])->getIds();

			if($cache[$eProof['siren']] !== []) {
				return $cache[$eProof['siren']];
			}

		}

		return $eProof['thirdParty']->empty() ? [] : [$eProof['thirdParty']['id']];

	}

	/**
	 * Les factures reçues de ces vendeurs qui portent un numéro. Une facture
	 * sans vendeur ne se signale jamais : son tiers n'a pas pu être résolu depuis le flux.
	 *
	 * @param int[] $sellers
	 */
	private static function getInvoicingCandidates(array $sellers): \Collection {

		if($sellers === []) {
			return new \Collection();
		}

		return \invoicing\Invoicing::model()
			->select(['id', 'seller', 'number'])
			->whereDirection(\invoicing\Invoicing::IN)
			->whereSeller('IN', array_unique($sellers))
			->whereNumber('!=', NULL)
			->getCollection();

	}

	/**
	 * La facture la plus récente dont le vendeur est l'un de ceux du justificatif et dont le numéro
	 * normalisé est le sien, hors paire gardée.
	 *
	 * @param int[] $sellers
	 * @param int[] $excluded
	 */
	private static function getInvoicing(Proof $eProof, array $sellers, \Collection $cInvoicing, array $excluded): \invoicing\Invoicing {

		$eInvoicingFound = new \invoicing\Invoicing();

		foreach($cInvoicing as $eInvoicing) {

			if(
				in_array($eInvoicing['seller']['id'], $sellers, TRUE) and
				in_array($eInvoicing['id'], $excluded, TRUE) === FALSE and
				ProofLib::getNumberKey($eInvoicing['number']) === $eProof['numberKey'] and
				($eInvoicingFound->empty() or $eInvoicing['id'] > $eInvoicingFound['id'])
			) {
				$eInvoicingFound = $eInvoicing;
			}

		}

		return $eInvoicingFound;

	}

	/** Recompare les justificatifs de la structure aux factures reçues, à l'arrivée d'une nouvelle (D5). */
	public static function push(\structure\Structure $eStructure): void {

		if(
			$eStructure->acceptProof() === FALSE or
			$eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
		) {
			return;
		}

		// Une ligne par structure, que tout geste de rapprochement pousse : écrite dans sa transaction, elle y
		// resterait verrouillée jusqu'au commit, et deux gestes simultanés s'y bloqueraient en deadlock
		\queue\QueueLib::pushAfterCommit($eStructure['id'], self::TREAT, $eStructure['id']);

	}

	/**
	 * Le consommateur de la file : les justificatifs actifs et lus, sans facture, qui portent un numéro et
	 * un tiers ou un SIREN, sont comparés aux factures reçues de leurs vendeurs, lues en une requête. Le
	 * doublon ne dépend pas des factures et n'est pas recalculé ici.
	 *
	 * Chaque écriture relit le justificatif sous verrou : une lecture ou une correction passée entre-temps
	 * a déjà fait sa propre comparaison, et la nôtre, faite sur ses valeurs d'avant, est abandonnée. Une
	 * facture reçue pendant la tâche y pousse une tâche que la file absorbe dans celle-ci : la plus
	 * grande facture, relue à la fin, la fait repartir.
	 *
	 * La même tâche recompare les propositions d'opérations, de lignes de caisse et de groupes
	 * d'écritures (L2c, R-14, R-16d), avec les mêmes témoins : la plus grande opération, la plus grande
	 * ligne de caisse et la plus grande écriture, plus un dernier : la répartition des opérations entre
	 * justificatifs, qui se refait quand une proposition ou un rejet est tombé pendant son calcul
	 * (`SuggestionLib::matchStructure()`). Une ligne de caisse ou une écriture modifiée en place
	 * pendant la tâche ne la relance pas, et sa proposition reste fausse jusqu'à la poussée suivante :
	 * perte assumée, une proposition se rejette d'un clic et n'écrit rien en comptabilité.
	 */
	public static function treatByTask(\queue\Task $eTask): void {

		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		// Ouverte avant ses fonctionnalités : la file sert ses tâches dans un seul processus, où la structure de la
		// tâche précédente ne borne pas la lecture de celle-ci
		\structure\StructureLib::connectDatabase($eStructure);

		if($eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			return;
		}

		$lastInvoicing = self::getLastInvoicing();
		$lastTargets = SuggestionLib::getLastTargets();
		$lastSuggestion = SuggestionLib::getLastSuggestion();

		$cProof = Proof::model()
			->select(array_merge(['id'], self::PROPERTIES))
			->whereStatus(Proof::ACTIVE)
			->whereReading(Proof::READ)
			// `Proof::isOther()`, `Proof::isCashMovement()`, `Proof::isPaymentNotice()`, `Proof::isSocialContribution()`, `Proof::isPaymentSchedule()`, `Proof::isTaxPayment()`, `Proof::isReminder()`, `Proof::isPayoutStatement()`, `Proof::isPayslip()` et `Proof::isBankStatement()`, comme dans `match()`
			->or(
				fn() => $this->whereNature(NULL),
				fn() => $this->whereNature('NOT IN', [Proof::OTHER, Proof::CASH_WITHDRAWAL, Proof::CASH_DEPOSIT, Proof::CHEQUE_DEPOSIT, Proof::PAYMENT_NOTICE, Proof::SOCIAL_CONTRIBUTION, Proof::PAYMENT_SCHEDULE, Proof::TAX_PAYMENT, Proof::REMINDER, Proof::PAYOUT_STATEMENT, Proof::PAYSLIP, Proof::BANK_STATEMENT]),
			)
			->whereInvoicing(NULL)
			->whereNumberKey('!=', NULL)
			->or(
				fn() => $this->whereThirdParty('!=', NULL),
				fn() => $this->whereSiren('!=', NULL),
			)
			->getCollection(index: 'id');

		$cache = [];
		$sellers = [];

		foreach($cProof as $eProof) {
			$sellers[$eProof['id']] = self::getSellers($eProof, $cache);
		}

		$cInvoicing = self::getInvoicingCandidates(array_merge(...array_values($sellers)));

		// Aucune facture candidate ne dispense pas de relire la plus grande à la fin : une facture reçue
		// pendant la tâche n'aurait sinon personne pour la comparer
		if($cInvoicing->notEmpty()) {

			$excluded = self::getInvoicingDistinct($cProof->getIds());

			foreach($cProof as $eProof) {

				$eInvoicing = self::getInvoicing($eProof, $sellers[$eProof['id']], $cInvoicing, $excluded[$eProof['id']] ?? []);

				if($eInvoicing->notEmpty()) {
					self::write($eProof, $eInvoicing);
				}

			}

		}

		$stable = SuggestionLib::matchStructure($lastSuggestion);

		if(self::getLastInvoicing() !== $lastInvoicing) {
			throw new \queue\TaskPostponed('Invoicing received during the match', minutes: 1);
		}

		if(SuggestionLib::getLastTargets() !== $lastTargets) {
			throw new \queue\TaskPostponed('Cashflow or cash received during the match', minutes: 1);
		}

		if($stable === FALSE) {
			throw new \queue\TaskPostponed('Suggestions changed during the match', minutes: 1);
		}

	}

	private static function write(Proof $eProof, \invoicing\Invoicing $eInvoicing): void {

		Proof::model()->beginTransaction();

			$eProofLocked = Proof::model()
				->select(array_merge(['id', 'invoicing'], self::PROPERTIES))
				->whereId($eProof)
				->getForUpdate();

			if(
				$eProofLocked->notEmpty() and
				$eProofLocked['invoicing']->empty() and
				$eProofLocked->isOther() === FALSE and
				$eProofLocked->isCashMovement() === FALSE and
				$eProofLocked->isPaymentNotice() === FALSE and
				$eProofLocked->isSocialContribution() === FALSE and
				$eProofLocked->isPaymentSchedule() === FALSE and
				$eProofLocked->isTaxPayment() === FALSE and
				$eProofLocked->isReminder() === FALSE and
				$eProofLocked->isPayoutStatement() === FALSE and
				$eProofLocked->isPayslip() === FALSE and
				$eProofLocked->isBankStatement() === FALSE and
				$eProofLocked['status'] === $eProof['status'] and
				$eProofLocked['numberKey'] === $eProof['numberKey'] and
				$eProofLocked['siren'] === $eProof['siren'] and
				$eProofLocked['thirdParty']->is($eProof['thirdParty'])
			) {

				$eProofLocked['invoicing'] = $eInvoicing;

				ProofLib::update($eProofLocked, ['invoicing']);

			}

		Proof::model()->commit();

	}

	private static function getLastInvoicing(): ?int {

		return \invoicing\Invoicing::model()->getValue(new \Sql('MAX(id)', 'int'));

	}

}
?>
