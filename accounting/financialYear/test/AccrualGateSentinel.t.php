<?php
namespace financialYear;

/**
 * Test-sentinelle : tout ce que la comptabilité à l'engagement ajoute au produit passe par la
 * porte `FinancialYear::isAccrualEnabled()`.
 *
 * La porte (`FinancialYearSetting::ACCRUAL_STRUCTURE_EXCLUDED`) n'a de valeur que si chaque lot
 * la consulte. Rien dans le code ne le rappelle à celui qui écrira une pièce de règlement ou une
 * balance lettrée dans six mois, dans un autre package : la constante du compte d'attente et les
 * colonnes de lettrage se lisent sans elle, et le produit changerait alors de comportement pour
 * les structures exclues, dont l'exercice ACCRUAL est tenu en trésorerie.
 *
 * La règle : un fichier PHP hors tests qui cite un des symboles propres à l'engagement (le
 * compte d'attente de TVA des deux côtés, la lettre et la date de lettrage) cite aussi
 * `isAccrualEnabled`, ou une réponse de `GATES` qui l'appelle elle-même, ou est déclaré dans
 * `EXEMPT` avec sa raison. Les deux sens sont tenus :
 * un fichier apparu sans porte échoue en se nommant, une exemption dont le fichier ne cite
 * plus rien échoue aussi.
 *
 * ⚠️ Ce qu'elle ne voit pas, et qui est dit plutôt que tu : l'empreinte de la facture
 * (`Invoice.accountingHash`, D3) porte le même nom que celle des règlements, des ventes, des
 * cagnottes et du cahier de caisse, et une lecture par jetons ne distingue pas la table. Elle
 * est gardée par les tests de comportement de l'import (lot 1), pas ici.
 *
 * Lancement : dev/test package=financialYear file=AccrualGateSentinel
 */
class AccrualGateSentinelTest extends \dev\SentinelTest {

	/**
	 * Les symboles que seule la comptabilité à l'engagement emploie. Comparés sans casse et par
	 * inclusion, pour attraper `whereLettering()` comme `'lettering'`.
	 */
	const SYMBOLS = ['VAT_SELL_PENDING_CLASS', 'VAT_BUY_PENDING_CLASS', 'lettering', 'letteredAt'];

	/**
	 * La porte, et les réponses d'exercice qui la composent sans rien en retirer : celui qui les
	 * appelle la consulte (`FinancialYear::acceptThirdPartyBalance()`, qui réunit les pages des
	 * comptes de tiers et la fiche d'un tiers).
	 */
	const GATES = ['isAccrualEnabled', 'acceptThirdPartyBalance'];

	/**
	 * Les fichiers qui citent un symbole sans consulter la porte, avec la raison pour laquelle
	 * ils n'ont pas à le faire : ils posent ce que la porte protège, ils ne l'emploient pas.
	 */
	const EXEMPT = [
		'accounting/account/Account.s.php' => 'définit les constantes des deux comptes d\'attente',
		'accounting/company/page/configure/vatPendingAccount.p.php' => 'pose les comptes d\'attente dans les plans de toutes les structures (D2), que l\'engagement soit ouvert ou non',
		'accounting/journal/module/Operation.m.php' => 'module généré, déclare les colonnes lettering et letteredAt',
		'accounting/financialYear/lib/Fec.l.php' => 'restitue aux colonnes EcritureLet et DateLet ce que les écritures portent : un FEC dit la base telle qu\'elle est, et une lettre posée porte ouverte ne disparaît pas du fichier parce que la porte s\'est refermée',
		'accounting/financialYear/ui/Import.u.php' => 'écrit la phrase du refus de retrait que ImportLib::getWithdrawRefusals() calcule sans consulter la porte : une lettre posée porte ouverte reste sur la ligne quand la porte se referme, et retirer l\'import déferait le lettrage de sa contrepartie',
		'accounting/journal/ui/ThirdPartyBalance.u.php' => 'affiche la lettre que ThirdPartyBalanceLib::getOperations() lui prépare : la porte est consultée dans ce Lib, qui ne rend aucune écriture porte close, et la page refuse l\'adresse',
		'accounting/bank/ui/Statement.u.php' => 'imprime dans le relevé bancaire les lettres que StatementLib::attachAccounting() lui prépare : la porte est consultée dans ce Lib, qui ne pose aucune lettre porte close',
		'accounting/bank/view/cashflow.v.php' => 'passe à CashflowUi::list() la colonne que ThirdPartyBalanceLib::attachLetterings() a préparée : la porte est consultée dans ce Lib, qui ne retient aucune ligne porte close',
		'accounting/journal/ui/Alert.u.php' => 'porte les messages des refus de LetteringLib::letter() et unletter(), qui consultent la porte avant de lever le moindre d\'entre eux',
		'internal/securing/lib/Log.l.php' => 'range dans la trace la lettre que LetteringLib::letter() et unletter() lui passent, après avoir consulté la porte',
		'accounting/vat/lib/Vat.l.php' => 'lit les bascules de TVA que les écritures portent : une ligne de compte d\'attente n\'existe que si l\'import l\'a écrite porte ouverte (ImportLib), et la déclaration lit par période et non par exercice, donc une porte refermée ne retire pas de la déclaration une TVA déjà basculée',
		'accounting/financialYear/lib/EntryBalance.l.php' => 'met hors taxes la dépréciation d\'une créance du bilan d\'entrée au rapport de sa pièce de l\'exercice clos, dont la TVA peut attendre au compte d\'attente : la ligne n\'existe que si l\'import ou la clôture l\'a écrite, et une porte refermée ne retire pas cette TVA de la créance (BOI-BIC-PROV-40-20 § 230)',
		'accounting/vat/lib/Raw.l.php' => 'écarte de la base des cessions le produit dont la TVA attend au compte d\'attente, même périmètre que VatLib::getTurnoverOperations() dont les formulaires retranchent ce total',
		'internal/securing/ui/Log.u.php' => 'rédige la trace d\'un lettrage ou d\'un délettrage déjà fait : le journal des actions dit ce qui a eu lieu, que la porte soit close ensuite ou non',
		'accounting/financialYear/lib/Reprise.l.php' => 'duplicate() refuse de retirer une écriture lettrée : une lettre posée porte ouverte reste sur la ligne quand la porte se referme, et la supprimer déferait le lettrage de sa contrepartie',
		'accounting/journal/lib/Data.o.php' => 'déclare la règle d\'anonymisation de la colonne lettering, qu\'une copie des sauvegardes garde telle quelle : ne lit ni n\'écrit aucune écriture',
		'accounting/journal/page/book.p.php' => 'passe le filtre de lettrage de l\'adresse à BookLib::readFilters(), qui consulte la porte et ne le retient pas porte close',
		'accounting/journal/page/pdf/book.p.php' => 'passe le filtre de lettrage de l\'adresse à BookLib::readFilters(), qui consulte la porte et ne le retient pas porte close',
		'accounting/journal/view/book.v.php' => 'passe à BookUi::getBook() la colonne « Lettre » que BookLib::hasLetter() a décidée, sur des lettres que attachLettering() ne pose que porte ouverte',
		'accounting/journal/view/pdf/book.v.php' => 'passe à PdfUi::book() le filtre que BookLib::readFilters() a retenu après avoir consulté la porte',
		'accounting/journal/ui/Pdf.u.php' => 'affiche la colonne « Lettre » et le filtre du titre sur décision de la page, qui les tient de BookLib::hasLetter() et readFilters(), tous deux gardés par la porte',
		'accounting/overview/lib/Pdf.l.php' => 'recopie dans l\'adresse du PDF les filtres du grand livre tels que la page les a reçus : la page du PDF les relit par BookLib::readFilters(), qui consulte la porte',
		'base/structure/lib/Fixture.l.php' => 'déclare les deux comptes d\'attente au plan de l\'exercice du décor, comme vatPendingAccount les pose dans tous les plans : le décor ouvre les comptes, il n\'écrit aucune ligne dessus',
		'accounting/proof/lib/Cashflow.l.php' => 'tient pour justifié le paiement lettré avec un achat justifié (getLetteredWithProofSql()) : la requête couvre les opérations de tous les exercices ouverts, donc la porte se lit par exercice, en SQL sur l\'accountingType, et par structure sur acceptAccrual(), isAccrualEnabled() ne répondant que pour un exercice donné',
		'connector/lawWatch/lib/Obligation.l.php' => 'nomme Lettering.t.php parmi les preuves du registre de conformité : un chemin de test, qui ne lit ni n\'écrit aucune écriture',
		'accounting/account/lib/AncillaryMove.l.php' => 'refuse de déplacer une écriture lettrée (Operation::getAncillaryMoveRefusal()) : une lettre posée porte ouverte reste sur la ligne quand la porte se referme, et déplacer l\'écriture déferait le lettrage de sa contrepartie',
		'accounting/fees/lib/Payment.l.php' => 'lit le lettrage des comptes fournisseurs pour dater le paiement d\'une charge : BeneficiaryLib ne l\'appelle que sur des exercices dont isAccrualEnabled() répond oui (readAccrual(), getOpenFromAccrual())',
		'accounting/financialYear/lib/FecVerify.l.php' => 'compte les lignes lettrées du FEC et de la base pour le contrôle de reprise en ligne de commande : la section est retirée de la page « Finir la reprise » (SECTIONS_FINISH_EXCLUDED), et elle constate ce que la base porte face au fichier, quel que soit le régime, sans poser aucune lettre',
		'accounting/bank/ui/Cashflow.u.php' => 'affiche les lettrages que la page lui fait descendre : ThirdPartyBalanceLib::attachLetterings() ne les lit que sur un exercice dont isAccrualEnabled() répond oui',
	];

	/**
	 * Les fichiers PHP du dépôt hors tests, sans cette sentinelle : ses constantes portent les
	 * symboles qu'elle cherche.
	 *
	 * @return array<string, string>
	 */
	private function getFiles(): array {

		$files = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(
				str_contains($file, '/test/') or
				str_contains($file, '/nodejs/') or
				$file === 'accounting/financialYear/test/AccrualGateSentinel.t.php'
			) {
				continue;
			}

			$files[$file] = $path;

		}

		return $files;

	}

	/**
	 * Les lignes d'un code qui citent un symbole, et si la porte y est consultée.
	 *
	 * Espaces et commentaires sont déjà retirés par `SentinelLib::getTokens()` : une mention dans
	 * un docblock ne compte pas, ce qui est voulu, un commentaire ne changeant aucun comportement.
	 *
	 * @return array{0: int[], 1: bool}
	 */
	private function scan(string $code): array {

		$lines = [];
		$gated = FALSE;

		foreach(\dev\SentinelLib::getTokens($code) as [$type, $text, $line]) {

			if(in_array($text, self::GATES, TRUE)) {
				$gated = TRUE;
				continue;
			}

			foreach(self::SYMBOLS as $symbol) {

				if(stripos($text, $symbol) !== FALSE) {
					$lines[] = $line;
					break;
				}

			}

		}

		return [array_values(array_unique($lines)), $gated];

	}

	/**
	 * Tout fichier qui cite un symbole de l'engagement consulte la porte, ou est déclaré.
	 */
	public function testEveryUseIsGatedOrDeclared(): void {

		$ungated = [];
		$files = $this->getFiles();

		foreach($files as $file => $path) {

			[$lines, $gated] = $this->scan(file_get_contents($path));

			if($lines === [] or $gated or array_key_exists($file, self::EXEMPT)) {
				continue;
			}

			$ungated[] = $file.':'.implode(',', $lines);

		}

		// Un plancher : si le balayage ne lisait plus rien, la liste serait vide et le test vert.
		$this->assertTrue(count($files) > 1000, 'le balayage a lu '.count($files).' fichiers, il en lisait plus de 1000');

		$this->assertEquals([], $ungated, 'cite un symbole de l\'engagement sans passer par '.implode('() ni ', self::GATES).'(), ni exemption déclarée : '.implode(' · ', $ungated));

	}

	/**
	 * Chaque réponse de `GATES` autre que la porte appelle la porte dans son corps.
	 *
	 * Sans ce sens, une réponse qui cesserait de la consulter ouvrirait sans porte tous les
	 * fichiers qui la citent, et la sentinelle resterait verte.
	 */
	public function testEveryGateCallsTheGate(): void {

		$ungated = [];

		foreach(array_slice(self::GATES, 1) as $gate) {

			$method = new \ReflectionMethod(FinancialYear::class, $gate);
			$lines = array_slice(file($method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1);

			$texts = array_column(\dev\SentinelLib::getTokens('<?php '.implode('', $lines)), 1);

			if(in_array(self::GATES[0], $texts, TRUE) === FALSE) {
				$ungated[] = $gate;
			}

		}

		$this->assertEquals([], $ungated, 'réponse de GATES qui n\'appelle plus '.self::GATES[0].'() : '.implode(' · ', $ungated));

	}

	/**
	 * Toute exemption décrit encore un fichier qui cite un symbole sans consulter la porte.
	 *
	 * Sans ce sens, une exemption survivrait au fichier qu'elle couvrait, et couvrirait demain une
	 * lecture que personne n'a relue.
	 */
	public function testEveryExemptionStillMatches(): void {

		$files = $this->getFiles();
		$stale = [];

		foreach(self::EXEMPT as $file => $reason) {

			if(array_key_exists($file, $files) === FALSE) {

				// Un fichier privé que l'export retire de la copie publiée reste exempté dans le dépôt de l'équipe
				if(\dev\SentinelLib::isRemovedByExport($file) === FALSE) {
					$stale[] = $file.' · fichier introuvable';
				}

				continue;

			}

			[$lines, $gated] = $this->scan(file_get_contents($files[$file]));

			if($lines === []) {
				$stale[] = $file.' · ne cite plus aucun symbole';
			} else if($gated) {
				$stale[] = $file.' · consulte la porte, l\'exemption ne sert plus';
			}

		}

		$this->assertEquals([], $stale, 'exemption de EXEMPT qui ne décrit plus rien : '.implode(' · ', $stale));

	}

	/**
	 * Le détecteur trouve la forme fautive et laisse passer ses voisines.
	 */
	public function testScanKnowsHowToFind(): void {

		[$lines, $gated] = $this->scan('<?php $e[\'lettering\'] = $x; Operation::model()->whereLetteredAt(NULL);');
		$this->assertEquals([1], $lines, 'la lettre et la date de lettrage sont vues, une fois par ligne');
		$this->assertFalse($gated, 'sans appel à la porte');

		[$lines, $gated] = $this->scan("<?php\n\$class = \\account\\AccountSetting::VAT_SELL_PENDING_CLASS;\nif(\$eFinancialYear->isAccrualEnabled()) {}");
		$this->assertEquals([2], $lines, 'le compte d\'attente est vu à sa ligne');
		$this->assertTrue($gated, 'et la porte est consultée');

		[$lines, $gated] = $this->scan('<?php // lettering letteredAt VAT_BUY_PENDING_CLASS
$hash = $ePayment[\'accountingHash\'];');
		$this->assertEquals([], $lines, 'un commentaire ne compte pas, et l\'empreinte des règlements n\'est pas un symbole de l\'engagement');
		$this->assertFalse($gated);

	}

}
?>
