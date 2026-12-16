<?php
namespace preaccounting;

/**
 * Les deux paires d'identifiants que l'écran des ventes fusionné mêle, et le préfixe qui les sépare.
 *
 * La règle : depuis la fusion, un rang de la liste des comptes manquants porte soit des objets de la
 * base commune (`selling\Item`, `selling\Invoice`), soit des objets de la base de la structure
 * (`invoicing\Line`, `invoicing\Invoicing`). Deux bases, donc deux séquences d'identifiants
 * indépendantes : rien n'empêche un `Line` 42 et un `Item` 42 de coexister dans la même liste.
 * `ResumeLib::getCoupleKey()` et `getReferentKey()` préfixent de la nature pour cette seule raison.
 *
 * ⚠️ Pourquoi ce test existe plutôt qu'un contrôle sur les données de dev : les plages réelles ne se
 * recouvrent pas — `selling\Item` va de 77 766 à 2 203 330, `invoicing\Line` de 1 à 795 sur les
 * structures qui servent les deux natures. Un contrôle sur le parc passerait au vert sans rien
 * prouver. Les identifiants sont donc fabriqués, égaux d'une nature à l'autre.
 *
 * ⚠️ Et le contrôle d'une paire ne vaut pas pour l'autre. Les couples (ligne, article) pilotent
 * `getRows()`, les factures pilotent le décompte du panneau : deux chemins, deux preuves. Tenir la
 * seconde pour acquise depuis la première est exactement l'erreur que ce chantier a corrigée
 * plusieurs fois.
 *
 * Aucune écriture : tout se construit en mémoire, les deux méthodes contrôlées étant pures.
 *
 * Lancement : dev/test package=preaccounting file=SaleAccountKey
 */
class SaleAccountKeyTest extends \Test {

	/** Le même identifiant des deux côtés : c'est le cas que les plages du parc ne produisent pas. */
	private const ID = 42;

	/**
	 * Paire 1 · un couple. Deux rangs portant chacun un objet d'id 42 mais de nature différente : le
	 * geste posé sur l'un ne doit ramener que lui.
	 */
	public function testGetRowsSeparatesLineAndItemOfTheSameId(): void {

		$cRow = $this->buildRows();

		$cRowLine = SaleAccountLib::getRows($cRow, ['line-'.self::ID]);
		$cRowItem = SaleAccountLib::getRows($cRow, ['item-'.self::ID]);

		$this->assertEquals(1, $cRowLine->count(), 'la clé de ligne ne ramène que le rang électronique');
		$this->assertEquals('electronique', $cRowLine->first()['name']);

		$this->assertEquals(1, $cRowItem->count(), 'la clé d\'article ne ramène que le rang classique');
		$this->assertEquals('classique', $cRowItem->first()['name']);

	}

	/**
	 * La preuve que le contrôle sait échouer, et elle tombe sur le code de production : les mêmes
	 * rangs indexés par identifiant nu sont passés à la **vraie** `getRows()`, qui en apparie deux là
	 * où elle doit n'en apparier qu'un.
	 *
	 * ⚠️ Réimplémenter la lecture sans préfixe ne prouverait que la discrimination du scénario, pas
	 * que la méthode contrôlée échoue. C'est la même exigence que le reste du chantier : un contrôle
	 * doit prouver qu'il sait trouver, sur l'objet qu'il contrôle.
	 */
	public function testGetRowsWithoutPrefixMatchesBothRows(): void {

		$this->assertEquals(2, SaleAccountLib::getRows($this->buildRows(bare: TRUE), [(string)self::ID])->count(), 'sans préfixe, la vraie getRows() apparie les deux natures');

	}

	/**
	 * Paire 2 · une facture. Une `selling\Invoice` et une `invoicing\Invoicing` du même id comptent
	 * pour deux factures, jamais pour une.
	 */
	public function testCountInvoicesSeparatesInvoiceAndInvoicingOfTheSameId(): void {

		$this->assertEquals(2, SaleAccountLib::countInvoices($this->buildRows()), 'deux natures de facture, deux factures');

	}

	/**
	 * ⚠️ Et la preuve de la seconde paire se fait séparément, sur la seconde méthode : un contrôle
	 * juste sur les couples ne dit rien des factures. Deux factures de natures différentes portant
	 * le même identifiant doivent compter deux, et c'est ce que le préfixe rend possible — la
	 * démonstration inverse vit dans le témoin ci-dessous, où le décompte tombe à un.
	 */
	public function testCountInvoicesCollapsesWithoutTheNatureInTheKey(): void {

		$invoices = [];

		foreach($this->buildRows() as $eRow) {
			foreach($eRow['cInvoice'] as $eInvoice) {
				$invoices[$eInvoice['id']] = TRUE;
			}
			foreach($eRow['cInvoicing'] as $eInvoicing) {
				$invoices[$eInvoicing['id']] = TRUE;
			}
		}

		$this->assertEquals(1, count($invoices), 'la même indexation sans la nature confond les deux factures');
		$this->assertEquals(2, SaleAccountLib::countInvoices($this->buildRows()), 'celle de production les distingue');

	}

	/**
	 * Troisième paire · la clé du rang. Un libellé d'article qui reproduit exactement l'étiquette
	 * composite d'un rang électronique (`<tiers>|<libellé>|<cible>`) ne doit pas occuper la même
	 * case que lui.
	 *
	 * ⚠️ Le cas est fabriqué parce qu'il ne s'observe pas : 37 libellés du parc sur 1 606 714
	 * contiennent un `|`, aucun de cette forme. Une population nulle n'est pas une contrainte, et le
	 * séparateur n'est réservé nulle part.
	 */
	public function testRowKeySeparatesAnItemLabelShapedLikeAnElectronicKey(): void {

		$label = '123456789|Foo|product';

		$keyItem = ResumeLib::getRowKey(new \selling\Item(['id' => self::ID]), $label);
		$keyLine = ResumeLib::getRowKey(new \invoicing\Line(['id' => self::ID]), $label);

		$this->assertDiffer($keyItem, $keyLine, 'deux natures, deux cases, même étiquette');

		// La collection est ce qui écrase : elle doit garder les deux rangs, pas le dernier posé.
		$cRow = new \Collection();
		$cRow->offsetSet($keyItem, new \selling\Item(['name' => 'classique']));
		$cRow->offsetSet($keyLine, new \invoicing\Line(['name' => 'electronique']));

		$this->assertEquals(2, $cRow->count(), 'les deux rangs cohabitent');

	}

	/**
	 * La preuve que ce contrôle-là sait échouer : la même étiquette sans la nature ne fait qu'une
	 * case, et `offsetSet()` écrase le premier rang sans rien signaler.
	 */
	public function testRowKeyWithoutNatureCollapsesBothRows(): void {

		$label = '123456789|Foo|product';

		$cRow = new \Collection();
		$cRow->offsetSet($label, new \selling\Item(['name' => 'classique']));
		$cRow->offsetSet($label, new \invoicing\Line(['name' => 'electronique']));

		$this->assertEquals(1, $cRow->count(), 'sans la nature, un rang chasse l\'autre');
		$this->assertEquals('electronique', $cRow->first()['name'], 'et c\'est le dernier posé qui reste');

	}

	/**
	 * Le même libellé servi par les deux branches d'articles — celle des factures et celle des
	 * ventes — tombe dans une seule case.
	 *
	 * ⚠️ L'écran des cagnottes fait tourner les trois branches de `getMissingAccounts()` dans le même
	 * appel : un libellé vendu une fois sous facture et une fois sous vente y produirait deux rangs
	 * si les deux branches n'en produisaient pas la même clé. Les deux passent par `getRowKey()` avec un
	 * `selling\Item`, donc la même case.
	 *
	 * ⚠️ Fabriqué parce que le parc ne peut pas le montrer : **0 des 815 règlements de cagnotte ne
	 * porte de facture**, et aucun n'atteint aujourd'hui l'écran d'import. Deux zéros, dont aucun
	 * n'est une contrainte du modèle.
	 */
	public function testBothItemBranchesShareOneRowKey(): void {

		$label = 'Courgette AB';

		$keyInvoice = ResumeLib::getRowKey(new \selling\Item(['id' => 1]), $label);
		$keySale = ResumeLib::getRowKey(new \selling\Item(['id' => 2]), $label);

		$this->assertEquals($keyInvoice, $keySale, 'facture et vente produisent la même clé pour un libellé identique');

		$cRow = new \Collection();
		$cRow->offsetSet($keyInvoice, new \selling\Item(['name' => $label]));
		$cRow->offsetSet($keySale, new \selling\Item(['name' => $label]));

		$this->assertEquals(1, $cRow->count(), 'un seul rang pour un seul libellé');

	}

	/**
	 * La preuve que ce contrôle-là sait échouer : c'est exactement l'état où le lot a laissé le code
	 * entre le préfixage de trois branches sur quatre et celui de la dernière — une branche préfixée
	 * face à une branche nue, donc deux rangs pour un libellé.
	 */
	public function testOneBranchLeftBareSplitsTheSameLabel(): void {

		$label = 'Courgette AB';

		$cRow = new \Collection();
		$cRow->offsetSet(ResumeLib::getRowKey(new \selling\Item(['id' => 1]), $label), new \selling\Item(['name' => $label]));
		$cRow->offsetSet($label, new \selling\Item(['name' => $label]));

		$this->assertEquals(2, $cRow->count(), 'une branche nue face à une branche préfixée dédouble le libellé');

	}

	/**
	 * Un rang de chaque nature, portant son couple et sa facture, tous d'identifiant self::ID.
	 *
	 * Les deux collections sont posées sur chaque rang, y compris vides : les deux lectures y accèdent
	 * sans garde, et un rang qui n'en porterait qu'une déplacerait le défaut dans l'appelant.
	 */
	/**
	 * La correction reprend les cibles du choix précédent depuis le POST : les clés de produit
	 * `<produit>|<colonne>` n'y valent que pour une colonne que getTargetsByCouples() sait produire,
	 * sans quoi un POST forgé écrirait n'importe quelle colonne du produit.
	 */
	public function testGetTargetsByKeysKeepsOnlyAccountColumns(): void {

		$targets = SaleAccountLib::getTargetsByKeys(
			[self::ID.'|privateAccountNumber', self::ID.'|proAccountNumber', self::ID.'|name', 'abc|privateAccountNumber', (string)self::ID],
			[(string)self::ID],
			[(string)self::ID]
		);

		$this->assertEquals([self::ID.'|privateAccountNumber', self::ID.'|proAccountNumber'], array_keys($targets['columns']));
		$this->assertEquals('proAccountNumber', $targets['columns'][self::ID.'|proAccountNumber']);
		$this->assertEquals(self::ID, $targets['products'][self::ID.'|privateAccountNumber']['id']);

		$this->assertEquals([self::ID], array_keys($targets['items']));
		$this->assertEquals([self::ID], array_keys($targets['lines']));

	}

	private function buildRows(bool $bare = FALSE): \Collection {

		$eLine = new \invoicing\Line(['id' => self::ID, 'name' => 'electronique']);
		$eItem = new \selling\Item(['id' => self::ID, 'name' => 'classique']);

		// $bare rejoue la forme d'avant le préfixe, pour la donner telle quelle au code de production.
		$key = fn(\Element $eElement) => $bare ? (string)$eElement['id'] : ResumeLib::getCoupleKey($eElement);

		$eRowLine = new \invoicing\Line([
			'id' => self::ID,
			'name' => 'electronique',
			'cLineCouple' => new \Collection([$key($eLine) => $eLine]),
			'cInvoicing' => new \Collection(['invoicing' => new \invoicing\Invoicing(['id' => self::ID])]),
			'cInvoice' => new \Collection(),
		]);

		$eRowItem = new \selling\Item([
			'id' => self::ID,
			'name' => 'classique',
			'cLineCouple' => new \Collection([$key($eItem) => $eItem]),
			'cInvoicing' => new \Collection(),
			'cInvoice' => new \Collection(['invoice' => new \selling\Invoice(['id' => self::ID])]),
		]);

		return new \Collection(['electronique' => $eRowLine, 'classique' => $eRowItem]);

	}

}
?>
