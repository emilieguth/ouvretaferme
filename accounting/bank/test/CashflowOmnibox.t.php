<?php
namespace bank;

/**
 * La recherche des opérations bancaires, en omnibox (`ui/CashflowOmnibox.u.php`).
 *
 * Deux contrats que le code ne peut rappeler à personne. L'inventaire des paramètres, troisième
 * contrat, vit dans sa sentinelle (`CashflowOmniboxSentinel.t.php`).
 *
 * **Une seule lecture de l'adresse.** La page construit sa recherche sur `readQuery()` : chaque
 * critère retenu ici est appliqué, chaque critère écarté ne l'est pas, et le jeton dit donc toujours
 * ce que fait la liste.
 *
 * **Le paramètre `status` partagé.** « Écritures comptables » et « Opérations supprimées » écrivent la
 * même clé : poser l'un doit retirer l'autre, et le jeton doit dire la bonne famille.
 *
 * Les opérations sont posées dans la transaction de la méthode, sur un compte qui n'appartient qu'au
 * décor : aucune donnée de la structure hôte n'est lue.
 *
 * Lancement : dev/test package=bank file=CashflowOmnibox
 */
class CashflowOmniboxTest extends BankFixtureTest {

	/**
	 * Ce que la recherche applique, et donc ce que le jeton annonce : les valeurs que la recherche
	 * interprète au lieu de les reprendre, et celles qu'elle écarte.
	 */
	public function testATokenSaysWhatTheSearchApplies(): void {

		$cas = [
			// Le montant se cherche dans les deux sens, et un montant nul ne filtre rien.
			['amount', '-25.34', '25.34'],
			['amount', '25.34', '25.34'],
			['amount', '0', NULL],
			['amount', 'abc', NULL],
			['amount', '1e400', NULL],
			// Une date mal formée ou impossible n'est pas appliquée.
			['periodStart', '2026-09-01', '2026-09-01'],
			['periodStart', '2026-02-31', NULL],
			['periodEnd', 'pasunedate', NULL],
			// Hors des valeurs proposées, la recherche ne filtre pas.
			['type', Cashflow::CREDIT, Cashflow::CREDIT],
			['type', 'foo', NULL],
			['status', Cashflow::DELETED, Cashflow::DELETED],
			['status', 'foo', NULL],
			// `applySearch()` ne connaît que ces trois valeurs.
			['reconciliationStatus', 'none', 'none'],
			['reconciliationStatus', Cashflow::PARTIAL, Cashflow::PARTIAL],
			['reconciliationStatus', 'foo', NULL],
			// Un identifiant qui n'en est pas un ne désigne rien.
			['id', 'abc', NULL],
			['id', '42', '42'],
			['import', '7', '7'],
			// Une liste d'identifiants s'écrit en chiffres séparés par des virgules, sans case vide.
			['ids', '12,34', '12,34'],
			['ids', '12', '12'],
			['ids', '12,,34', NULL],
			['ids', '12;34', NULL],
			['ids', '-12', NULL],
			// Une valeur vide n'est pas un critère.
			['memo', '', NULL],
			['memo', 'cotisation', 'cotisation'],
			['annotation', '', NULL],
			['annotation', 'cabinet', 'cabinet'],
			['annotated', 'yes', 'yes'],
			['annotated', 'no', 'no'],
			['annotated', 'foo', NULL],
		];

		$ui = new CashflowOmniboxUi();

		foreach($cas as [$criterion, $pose, $attendu]) {

			[, $filters] = $ui->readQuery([$criterion => $pose]);

			$this->assertEquals($attendu, $filters[$criterion] ?? NULL, $criterion.'='.$pose.' est appliqué comme '.($attendu ?? 'rien'));

		}

		// Posté en tableau, un identifiant ne devient pas 1 par la conversion de PHP.
		[, $filters] = $ui->readQuery(['id' => ['42']]);
		$this->assertEquals(NULL, $filters['id'] ?? NULL, 'un id posté en tableau ne désigne rien');

		// Le contexte traverse sans devenir un jeton, et ce qui n'est ni l'un ni l'autre est jeté.
		[$context, $filters] = $ui->readQuery(['year' => '3', 'payment' => '12', 'memo' => 'vir', 'foo' => 'bar']);
		$this->assertEquals(['year' => '3', 'payment' => '12'], $context, 'le contexte ne garde que ses clés');
		$this->assertEquals(['memo' => 'vir'], $filters, 'les filtres ne gardent que les critères');

	}

	/**
	 * « Opérations supprimées » et « Écritures comptables » écrivent la même clé : la famille se lit
	 * sur la valeur, et la suggestion de l'un retire l'autre de l'adresse.
	 */
	public function testTheSharedStatusKeepsTwoFamilies(): void {

		$ui = new CashflowOmniboxUi();

		$this->assertEquals(s("État"), $ui->getGroup('status', FALSE, Cashflow::DELETED), 'les opérations supprimées sont rangées sous « État »');
		$this->assertEquals(s("Écritures comptables"), $ui->getGroup('status', FALSE, Cashflow::WAITING), 'le reste de status est rangé sous « Écritures comptables »');

		$suggestions = $ui->getSuggestions($this->eStructure, [], ['status' => Cashflow::WAITING], [], '');

		$deleted = array_values(array_filter($suggestions, fn($suggestion) => $suggestion['value'] === 'status:'.Cashflow::DELETED));

		$this->assertEquals(1, count($deleted), '« Opérations supprimées » est proposé quand « Sans écriture comptable » est posé');
		$this->assertTrue(str_contains($deleted[0]['url'], 'status='.Cashflow::DELETED), 'la suggestion pose status=deleted');
		$this->assertFalse(str_contains($deleted[0]['url'], 'status='.Cashflow::WAITING), 'et retire status=waiting, que la recherche ne lirait plus');

		// Une opération désignée porte son propre état : aucune suggestion d'état n'aurait d'effet.
		$suggestions = $ui->getSuggestions($this->eStructure, [], ['id' => '42'], [], 'op');
		$this->assertEquals([], array_values(array_filter($suggestions, fn($suggestion) => str_starts_with($suggestion['value'], 'status:'))), 'aucun état proposé sous une opération désignée');

		$suggestions = $ui->getSuggestions($this->eStructure, [], ['status' => Cashflow::WAITING], [], '');

		// « État » vient après toutes les autres familles, comme la case à cocher du formulaire.
		$groups = array_values(array_unique(array_column($suggestions, 'group')));
		$this->assertEquals(s("État"), end($groups), 'la famille « État » ferme le déroulant : '.join(', ', $groups));

	}

	/**
	 * Sans comptabilité tenue dans Ouvretaferme, aucune opération n'a d'écriture : la famille se
	 * réduit à « Valide », comme le formulaire le faisait.
	 */
	public function testWithoutAccountingTheStatusIsValid(): void {

		$ui = new CashflowOmniboxUi();

		$choices = $ui->getChoices(new \structure\Structure());

		$this->assertEquals([Cashflow::WAITING => s("Valide"), Cashflow::DELETED => s("Opérations supprimées")], $choices['status'], 'sans comptabilité, « Valide » et les opérations supprimées');

		// Le contrôle sait distinguer : la structure hôte tient sa comptabilité.
		$this->assertTrue($this->eStructure->usesAccounting(), 'la structure hôte tient sa comptabilité');
		$this->assertTrue(isset($ui->getChoices($this->eStructure)['status'][Cashflow::ALLOCATED]), 'avec comptabilité, « Avec écriture comptable » est proposé');

	}

	/**
	 * La suggestion de montant impose la tolérance de 1 € du formulaire, même quand l'adresse porte
	 * `margin=0` : la page lit 0 par défaut, et c'est l'adresse qui l'emporterait sinon.
	 */
	public function testTheAmountSuggestionWritesItsTolerance(): void {

		$ui = new CashflowOmniboxUi();

		$suggestions = $ui->getSuggestions($this->eStructure, ['margin' => '0'], [], [], '25,34');

		$this->assertEquals('amount:25.34', $suggestions[0]['value'] ?? NULL, 'un nombre tapé propose d\'abord un montant');
		$this->assertTrue(str_contains($suggestions[0]['url'], 'margin=1'), 'la suggestion pose une tolérance de 1 €');
		$this->assertFalse(str_contains($suggestions[0]['url'], 'margin=0'), 'la tolérance de l\'adresse ne l\'emporte pas');

	}

	/**
	 * Les mois proposés sont ceux où le compte porte des opérations, du plus récent au plus ancien,
	 * sans les opérations supprimées : un mois qui ne rendrait rien n'est pas proposé.
	 */
	public function testTheMonthsAreThoseOfTheAccount(): void {

		$this->createBankCashflow(Cashflow::CREDIT, 10.00, 'Omnibox novembre', '2025-11-15');
		$this->createBankCashflow(Cashflow::CREDIT, 11.00, 'Omnibox janvier', '2026-01-03');
		$this->createBankCashflow(Cashflow::DEBIT, -12.00, 'Omnibox janvier bis', '2026-01-20');

		$eCashflowDeleted = $this->createBankCashflow(Cashflow::DEBIT, -13.00, 'Omnibox décembre supprimée', '2025-12-10');
		CashflowLib::deleteCasfhlow($eCashflowDeleted);

		$this->assertEquals(['2026-01-01', '2025-11-01'], CashflowLib::getMonthsByAccount($this->getBankAccount()), 'deux mois, le plus récent d\'abord, sans décembre dont la seule opération est supprimée');

		$this->assertEquals([], CashflowLib::getMonthsByAccount(new BankAccount()), 'aucun compte, aucun mois');

	}

	/**
	 * La famille « Annotation » porte le texte cherché et « annotées · non annotées » : poser l'un retire
	 * l'autre, et la recherche applique chacun sur les seules annotations de l'opération.
	 */
	public function testTheAnnotationFamily(): void {

		$ui = new CashflowOmniboxUi();

		$this->assertEquals(s("Annotation"), $ui->getGroup('annotation', FALSE), 'le texte est rangé sous « Annotation »');
		$this->assertEquals(s("Annotation"), $ui->getGroup('annotated', FALSE), 'annotées et non annotées aussi');

		$suggestions = $ui->getSuggestions($this->eStructure, [], ['annotated' => 'no'], [], 'cabinet');
		$text = array_values(array_filter($suggestions, fn($suggestion) => $suggestion['value'] === 'annotation:cabinet'));

		$this->assertEquals(1, count($text), 'le texte tapé est proposé dans les annotations');
		$this->assertFalse(str_contains($text[0]['url'], 'annotated='), 'et retire « Opérations non annotées »');

		$groups = array_values(array_unique(array_column($suggestions, 'group')));
		$this->assertEquals([s("Libellé"), s("Annotation")], array_slice($groups, 0, 2), 'la famille suit le libellé : '.join(', ', $groups));

		$suggestions = $ui->getSuggestions($this->eStructure, [], ['annotation' => 'cabinet'], [], 'annot');
		$annotated = array_values(array_filter($suggestions, fn($suggestion) => $suggestion['value'] === 'annotated:yes'));

		$this->assertEquals(1, count($annotated), '« Opérations annotées » est proposé sur sa frappe');
		$this->assertFalse(str_contains($annotated[0]['url'], 'annotation='), 'et retire le texte cherché');

		$this->setAdminOnline();

		$eCashflowCabinet = $this->createBankCashflow(Cashflow::DEBIT, -21.00, 'Omnibox annotée cabinet', '2026-03-02');
		$eCashflowOther = $this->createBankCashflow(Cashflow::DEBIT, -22.00, 'Omnibox annotée autre', '2026-03-03');
		$eCashflowNone = $this->createBankCashflow(Cashflow::DEBIT, -23.00, 'Omnibox cabinet sans annotation', '2026-03-04');

		foreach([[$eCashflowCabinet, 'Vu avec le cabinet'], [$eCashflowOther, 'Facture à retrouver']] as [$eCashflow, $text]) {
			$eAnnotation = new Annotation(['cashflow' => $eCashflow, 'text' => $text]);
			AnnotationLib::create($eAnnotation);
		}

		$search = fn(array $values) => CashflowLib::applySearch(new \Search(['bankAccount' => $this->getBankAccount()] + $values))
			->select('id')
			->sort(['id' => SORT_ASC])
			->getCollection()
			->getIds();

		$this->assertEquals([$eCashflowCabinet['id']], $search(['annotation' => 'cabinet']), 'le texte se cherche dans les annotations, pas dans le libellé');
		$this->assertEquals([$eCashflowCabinet['id'], $eCashflowOther['id']], $search(['annotated' => 'yes']), 'les opérations annotées');
		$this->assertEquals([$eCashflowNone['id']], $search(['annotated' => 'no']), 'les opérations non annotées');
		$this->assertEquals(3, count($search([])), 'sans critère, les trois opérations du compte');

	}

	/**
	 * Les opérations que l'import en comptabilité n'a pas pu proposer arrivent par leurs identifiants : la
	 * liste montre celles-là et rien d'autre. Un identifiant que la base de la structure ne porte pas ne
	 * ramène rien, et une liste vide ne filtre pas.
	 */
	public function testIdsKeepOnlyTheseOperations(): void {

		$this->setAdminOnline();

		$eCashflowFirst = $this->createBankCashflow(Cashflow::DEBIT, -31.00, 'Omnibox non proposée une', '2026-03-02');
		$eCashflowSecond = $this->createBankCashflow(Cashflow::DEBIT, -32.00, 'Omnibox non proposée deux', '2026-03-03');
		$eCashflowOther = $this->createBankCashflow(Cashflow::DEBIT, -33.00, 'Omnibox proposée', '2026-03-04');

		$ui = new CashflowOmniboxUi();

		$search = function(array $input) use($ui) {

			[, $filters] = $ui->readQuery($input);

			return CashflowLib::applySearch(CashflowLib::getSearch($filters, $this->getBankAccount(), new \financialYear\FinancialYear(), new Import()))
				->select('id')
				->sort(['id' => SORT_ASC])
				->getCollection()
				->getIds();

		};

		$idAbsent = Cashflow::model()->getValue(new \Sql('MAX(id)', 'int')) + 1000;

		$this->assertEquals([$eCashflowFirst['id'], $eCashflowSecond['id']], $search(['ids' => $eCashflowFirst['id'].','.$eCashflowSecond['id']]), 'la liste montre les opérations désignées');
		$this->assertEquals([$eCashflowFirst['id']], $search(['ids' => $eCashflowFirst['id'].','.$idAbsent]), 'un identifiant absent de la base ne ramène rien');
		$this->assertEquals([], $search(['ids' => (string)$idAbsent]), 'des identifiants tous absents de la base ne ramènent rien');
		$this->assertEquals([$eCashflowFirst['id'], $eCashflowSecond['id'], $eCashflowOther['id']], $search(['ids' => '']), 'une liste vide ne filtre pas');

	}

	/**
	 * Un lien qui désigne une opération ou un import pose un jeton ; un élément introuvable n'en pose
	 * pas, puisque la page n'applique alors aucun filtre.
	 */
	public function testALinkedElementGivesAToken(): void {

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 14.00, 'Omnibox lien', '2026-02-18');

		$ui = new CashflowOmniboxUi();

		$html = $ui->get($this->eStructure, [], ['id' => (string)$eCashflow['id']], $this->getBankAccount(), $eCashflow, new Import(), 1, CashflowOmniboxUi::IDS_UNPROPOSED);

		// Le gabarit du jeton porte la même classe qu'un jeton posé : c'est la famille qui distingue.
		$token = 'data-group="'.encode($ui->getGroup('id', FALSE)).'"';

		$this->assertTrue(str_contains($html, $token), 'l\'opération désignée donne son jeton');

		$html = $ui->get($this->eStructure, [], ['id' => '999999999'], $this->getBankAccount(), new Cashflow(), new Import(), 1, CashflowOmniboxUi::IDS_UNPROPOSED);

		$this->assertFalse(str_contains($html, $token), 'une opération introuvable ne donne aucun jeton');

	}

}
?>
