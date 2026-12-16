<?php
namespace financialYear;

/**
 * Le découpage des groupes d'écritures à l'ouverture d'un exercice.
 *
 * OpeningLib::getResultOperation() produit trois écritures. La première constate le résultat de
 * l'exercice clos, dans le journal des OD de bilan : elle appartient au bilan d'ouverture et
 * équilibre les à-nouveaux. Les deux suivantes affectent ce résultat au report à nouveau ou au
 * compte de l'exploitant, dans le journal des OD ordinaires : c'est la seule partie que
 * l'assemblée générale peut décider autrement.
 *
 * Ce test tient les deux invariants qui permettront de remplacer l'affectation sans toucher au
 * bilan, et qui ne se voient nulle part ailleurs.
 *
 * **Les deux groupes sont distincts.** Sans cela, retirer l'affectation emporterait le résultat, et
 * l'ouverture deviendrait déséquilibrée — un exercice déséquilibré n'est plus clôturable, pour de
 * bon.
 *
 * **Les deux hash se terminent par la même lettre.** C'est le piège de cette conception, et la
 * raison d'être du test. Onze endroits du code lisent le dernier caractère du hash comme « ceci est
 * une écriture d'ouverture » et l'écartent : FinancialYearLib::isBalanced(), qui compterait sinon
 * l'affectation dans la balance de l'exercice, OperationLib::countUnbalanced(), getPotentialAssets(),
 * Operation::acceptWrite()... Donner sa propre lettre à l'affectation paraît plus propre et casse
 * les onze d'un coup, sans aucune erreur visible. Si quelqu'un le tente, c'est ici que ça doit
 * s'arrêter.
 *
 * Lancement : dev/test package=financialYear file=OpeningAllocationHash
 */
class OpeningAllocationHashTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	// Vingt caractères, comme la colonne. L'affectation porte son marqueur en avant-dernière
	// position, la lettre des à-nouveaux reste la dernière des deux.
	private const HASH_OPENING = '0000000000000000000n';
	private const HASH_ALLOCATION = '111111111111111111rn';

	/**
	 * Un exercice clos de la structure du décor dont le résultat n'est pas nul : sur un résultat
	 * nul, getResultOperation() rend une collection vide et le test n'aurait rien à observer.
	 */
	private function withResult(): array {

		foreach(FinancialYearLib::getAll() as $eFinancialYear) {

			$eFinancialYearNext = FinancialYearLib::getNextFinancialYear($eFinancialYear);

			if($eFinancialYearNext->empty()) {
				continue;
			}

			if(round(\overview\IncomeStatementLib::computeResult($eFinancialYear), 2) !== 0.0) {
				return [$eFinancialYear, $eFinancialYearNext];
			}

		}

		throw new \Exception('Aucun exercice à résultat non nul suivi d\'un autre sur la structure du décor #'.static::STRUCTURE);

	}

	/**
	 * Les écritures que produit l'ouverture, au régime demandé.
	 *
	 * La structure du décor est une EARL (catégorie 6598). Pour observer le cas de l'entreprise
	 * individuelle, la catégorie est forcée sur l'élément en mémoire : rien n'est écrit, et
	 * getResultOperation() ne lit que cette propriété pour trancher.
	 */
	private function operations(bool $isIndividual): \Collection {

		[$eFinancialYearPrevious, $eFinancialYear] = $this->withResult();

		$eFinancialYear['legalCategory'] = $isIndividual
			? \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL
			: $eFinancialYear['legalCategory'];

		$this->assertEquals(
			$isIndividual,
			$eFinancialYear->isIndividual(),
			'le régime est bien celui qu\'on veut observer'
		);

		return OpeningLib::getResultOperation(
			$eFinancialYearPrevious,
			$eFinancialYear,
			self::HASH_OPENING,
			self::HASH_ALLOCATION
		);

	}

	/**
	 * En société, l'ouverture laisse le résultat au 120 ou au 129.
	 *
	 * L'affectation est une décision d'assemblée générale, datée de son procès-verbal, et
	 * l'assemblée se tient dans les six mois de la clôture. L'écrire au premier jour de l'exercice
	 * reviendrait à enregistrer une décision qui n'existe pas encore.
	 */
	public function testSocietyLeavesTheResultUnallocated(): void {

		$cOperation = $this->operations(isIndividual: FALSE);

		$this->assertEquals(1, $cOperation->count(), 'une seule écriture : le résultat');

		$eOperation = $cOperation->first();

		$this->assertEquals(self::HASH_OPENING, $eOperation['hash'], 'elle appartient au groupe du bilan');
		$this->assertEquals(
			\journal\JournalSetting::JOURNAL_CODE_OD_BILAN,
			$eOperation['journalCode']['code'],
			'et au journal des OD de bilan'
		);

	}

	/**
	 * En entreprise individuelle, l'affectation reste écrite à l'ouverture — il n'y a pas
	 * d'assemblée, le résultat revient à l'exploitant et la date du premier jour est la bonne. Le
	 * résultat suit les à-nouveaux, l'affectation part dans son propre groupe.
	 */
	public function testIndividualAllocatesInItsOwnGroup(): void {

		$cOperation = $this->operations(isIndividual: TRUE);

		$this->assertEquals(3, $cOperation->count(), 'trois écritures');

		$hashes = [];

		foreach($cOperation as $eOperation) {
			$hashes[] = $eOperation['hash'];
		}

		$this->assertEquals(self::HASH_OPENING, $hashes[0], 'le résultat reste dans le groupe du bilan');
		$this->assertEquals(self::HASH_ALLOCATION, $hashes[1], 'première jambe de l\'affectation');
		$this->assertEquals(self::HASH_ALLOCATION, $hashes[2], 'seconde jambe de l\'affectation');

		$this->assertTrue($hashes[0] !== $hashes[1], 'les deux groupes sont bien distincts');

	}

	/**
	 * Le résultat va dans le journal des OD de bilan, l'affectation dans celui des OD ordinaires.
	 * C'est ce qui fait que l'affectation ne réveille pas recalculateHasOpeningBalance() quand on la
	 * supprimera : deleteByHash() ne s'en préoccupe que pour un groupe de journal de bilan.
	 */
	public function testAllocationIsNotInTheBalanceSheetJournal(): void {

		$cOperation = $this->operations(isIndividual: TRUE);

		$codes = [];

		foreach($cOperation as $eOperation) {
			$codes[] = $eOperation['journalCode']['code'];
		}

		$this->assertEquals(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN, $codes[0], 'le résultat est une OD de bilan');
		$this->assertEquals(\journal\JournalSetting::JOURNAL_CODE_OD, $codes[1], 'affectation en OD ordinaire');
		$this->assertEquals(\journal\JournalSetting::JOURNAL_CODE_OD, $codes[2], 'affectation en OD ordinaire');

	}

	/**
	 * L'invariant qui protège les onze filtres : tout hash fabriqué par l'ouverture se termine par
	 * la lettre des à-nouveaux.
	 *
	 * Se lit sur le source plutôt que sur un appel, parce que c'est open() qui fabrique les hash
	 * réels et qu'il écrit en base. La règle ne porte pas sur le nombre de lettres employées — le
	 * marqueur de l'affectation en ajoute une seconde, légitimement — mais sur ce par quoi chaque
	 * hash se termine. C'est le geste qui paraît propre et casse tout : terminer le groupe de
	 * l'affectation par sa propre lettre au lieu de l'insérer devant.
	 */
	public function testEveryOpeningHashEndsWithTheRetainedLetter(): void {

		$source = file_get_contents(__DIR__.'/../lib/Opening.l.php');

		$this->assertTrue($source !== FALSE, 'le source de OpeningLib est lisible');

		// Les commentaires sont retirés avant lecture : ils parlent de generateHash() et le
		// contrôle les prendrait pour du code, ce qui le ferait dépendre de leur rédaction.
		$code = '';

		foreach(token_get_all($source) as $token) {

			if(is_array($token) and in_array($token[0], [T_COMMENT, T_DOC_COMMENT], TRUE)) {
				continue;
			}

			$code .= is_array($token) ? $token[1] : $token;

		}

		// Chaque fabrication de hash jusqu'au point-virgule : la lettre qui la termine est le dernier argument.
		preg_match_all('/generateHash\\([^;]*;/s', $code, $matches);

		// Les à-nouveaux, l'affectation du résultat, l'extourne des créances et dettes constatées à la clôture,
		// et l'extourne du livre des recettes quand l'exercice ne passe pas au réel
		$this->assertEquals(4, count($matches[0]), 'le contrôle trouve les quatre fabrications de hash');

		foreach($matches[0] as $expression) {

			$this->assertTrue(
				str_ends_with(rtrim(trim($expression), ';)'), 'HASH_LETTER_RETAINED'),
				'un hash de l\'ouverture ne se termine pas par la lettre des à-nouveaux : '.trim($expression)
			);

		}

		// L'extourne du livre des recettes ne fabrique un hash que hors passage au réel : au passage, elle
		// reprend celui des à-nouveaux, fabriqué avec la lettre retenue, pour rester dans le même groupe.
		$this->assertEquals(
			1,
			preg_match('/\$hash\s*=\s*\\\\journal\\\\OperationLib::generateHash\(\\\\journal\\\\JournalSetting::HASH_LETTER_RETAINED\);/', $code),
			'le hash des à-nouveaux est fabriqué avec la seule lettre des à-nouveaux'
		);

		$this->assertEquals(
			1,
			preg_match('/\$hashReversal\s*=\s*EntryBalanceLib::isFirstReal\([^;?]*\)\s*\?\s*\$hash\s*:\s*\\\\journal\\\\OperationLib::generateHash\(/', $code),
			'au passage au réel, l\'extourne du livre des recettes reprend le hash des à-nouveaux'
		);

	}

	/**
	 * Le marqueur qui rendra le groupe reconnaissable, et le garde qui l'accompagne. Il ne coiffe
	 * pas la lettre des à-nouveaux, il se glisse devant : le dernier caractère reste `n`.
	 */
	public function testAllocationIsIdentifiable(): void {

		$this->assertTrue(
			\journal\OperationLib::isResultAllocationHash(self::HASH_ALLOCATION),
			'le groupe de l\'affectation se reconnaît'
		);

		$this->assertTrue(
			\journal\OperationLib::isResultAllocationHash(self::HASH_OPENING) === FALSE,
			'un à-nouveau ne se fait pas passer pour une affectation'
		);

		$this->assertTrue(
			\journal\OperationLib::isResultAllocationHash(NULL) === FALSE,
			'un hash absent non plus'
		);

		$this->assertEquals(
			\journal\JournalSetting::HASH_LETTER_RETAINED,
			mb_substr(self::HASH_ALLOCATION, -1),
			'le marqueur ne remplace pas la lettre des à-nouveaux'
		);

		// La partie aléatoire de generateHash() est hexadécimale : la lettre du marqueur ne peut pas
		// y apparaître, donc aucun groupe existant ne peut se faire passer pour une affectation.
		$this->assertTrue(
			ctype_xdigit(\journal\JournalSetting::HASH_LETTER_ALLOCATION) === FALSE,
			'le marqueur est hors de l\'alphabet hexadécimal'
		);

	}

	/**
	 * Les deux jambes de l'affectation s'équilibrent entre elles. Sans cette propriété, isoler
	 * l'affectation dans son groupe la ferait remonter comme un groupe déséquilibré dans
	 * OperationLib::countUnbalanced(), qui compte par hash.
	 */
	public function testAllocationBalancesOnItsOwn(): void {

		$cOperation = $this->operations(isIndividual: TRUE);

		$balance = 0.0;

		foreach($cOperation as $eOperation) {

			if($eOperation['hash'] !== self::HASH_ALLOCATION) {
				continue;
			}

			$balance += ($eOperation['type'] === \journal\Operation::CREDIT)
				? $eOperation['amount']
				: -$eOperation['amount'];

		}

		$this->assertEquals(0.0, round($balance, 2), 'l\'affectation est équilibrée à elle seule');

	}

}
?>
