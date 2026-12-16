<?php
namespace invoicing;

/**
 * Verrouille l'unique écriture SQL du sens de l'argent, InvoicingLib::getIncomingFlowExpression(), et
 * son accord avec la seule écriture PHP, Invoicing::isIncomingFlow().
 *
 * La règle a deux formes parce que le rapprochement bancaire doit la poser sur toutes les factures
 * d'un tiers sans les charger, et que le reste du produit la pose sur un élément déjà lu. Ce qui
 * interdit qu'elles divergent n'est pas une convention mais ce test, sur le modèle de
 * `DirectionRole.t.php`, qui tient déjà les deux écritures du rôle.
 *
 * ⚠️ Le parc ne porte qu'un seul avoir mal typé (SGT26027100013796, un 380 à −20,44 € reçu le
 * 15/09/2026) et aucun avoir émis : la moitié des cas ci-dessous est fabriquée.
 *
 * Lancement : dev/test package=invoicing file=IncomingFlow
 */
class IncomingFlowTest extends \Test {

	const DIRECTIONS = [Invoicing::IN, Invoicing::OUT, NULL];

	// Une facture ordinaire, un avoir, un type auto-facturé, un type qui est les deux à la fois
	// (261 est dans les deux listes), et l'absence de type
	const TYPES = [380, 381, 389, 261, NULL];

	// Le montant du document, dont le signe entre dans la règle au même titre que le type
	const PRICES = [100.0, -100.0, 0.0];

	/**
	 * Le sens rendu par l'expression, pour chaque cas de l'espace d'états.
	 *
	 * Les lignes sont fabriquées dans un UNION plutôt qu'écrites : l'expression ne lit que quatre
	 * colonnes, aucune table n'est nécessaire pour l'évaluer, et rien n'est écrit en base.
	 *
	 * @return array<string, ?int> indexé « direction|type|prix », plus « absent » pour la ligne d'une
	 *                             jointure gauche sans facture en face
	 */
	private function getFlows(string $expression): array {

		$rows = [];

		foreach(self::DIRECTIONS as $direction) {

			foreach(self::TYPES as $type) {

				foreach(self::PRICES as $price) {

					$rows[] = 'SELECT "'.self::getKey($direction, $type, $price).'" AS cas, 1 AS id, '
						.($direction === NULL ? 'NULL' : '"'.$direction.'"').' AS direction, '
						.($type === NULL ? 'NULL' : $type).' AS type, '
						.$price.' AS priceIncludingVat';

				}

			}

		}

		$rows[] = 'SELECT "absent" AS cas, NULL AS id, NULL AS direction, NULL AS type, NULL AS priceIncludingVat';

		$sql = 'SELECT cas, '.$expression.' AS incoming FROM ('.implode(' UNION ALL ', $rows).') t';

		$flows = [];

		foreach(new \Database('payment')->select($sql)->fetchAll() as $row) {
			$flows[$row['cas']] = ($row['incoming'] === NULL) ? NULL : (int)$row['incoming'];
		}

		return $flows;

	}

	private static function getKey(?string $direction, ?int $type, float $price): string {
		return ($direction ?? 'NULL').'|'.($type ?? 'NULL').'|'.$price;
	}

	private static function getInvoicing(?string $direction, ?int $type, float $price): Invoicing {

		return new Invoicing([
			'direction' => $direction,
			'type' => $type,
			'priceIncludingVat' => $price,
		]);

	}

	public function testTheSqlAgreesWithTheElement(): void {

		$flows = $this->getFlows(InvoicingLib::getIncomingFlowExpression());

		$this->assertEquals(46, count($flows), 'les trois directions par les cinq types par les trois prix, plus la ligne sans facture');

		foreach(self::DIRECTIONS as $direction) {

			foreach(self::TYPES as $type) {

				foreach(self::PRICES as $price) {

					$key = self::getKey($direction, $type, $price);

					$this->assertEquals(
						self::getInvoicing($direction, $type, $price)->isIncomingFlow() ? 1 : 0,
						$flows[$key],
						$key
					);

				}

			}

		}

	}

	/**
	 * Le contrôle sait échouer : une expression qui ignore le signe diverge, et sur les seuls cas que
	 * le signe devait rattraper. Sans ce témoin, l'accord ci-dessus pourrait tenir par hasard.
	 */
	public function testAnExpressionBlindToTheSignWouldDiverge(): void {

		$creditNote = implode(', ', InvoicingSetting::CREDIT_NOTE_TYPE_CODES);
		$role = InvoicingLib::getRoleExpression();

		// Même garde sur le type que l'expression du produit, pour que le témoin ne diverge que sur ce
		// qu'il ignore, le signe, et pas sur la propagation d'un NULL
		$isCreditNote = '(type IS NOT NULL AND type IN ('.$creditNote.'))';

		$blind = 'IF(id IS NULL, NULL, IF('.$role.' = "'.Invoicing::OUT.'", NOT '.$isCreditNote.', '.$isCreditNote.'))';

		$divergent = array_keys(array_diff_assoc(
			$this->getFlows(InvoicingLib::getIncomingFlowExpression()),
			$this->getFlows($blind)
		));

		// Les seuls cas où le signe ajoute quelque chose : un document négatif qui n'est pas déjà un
		// avoir par son type. 261 en est un, il est dans les deux listes.
		$expected = [];

		foreach(self::DIRECTIONS as $direction) {

			foreach([380, 389, NULL] as $type) {
				$expected[] = self::getKey($direction, $type, -100.0);
			}

		}

		$this->assertEquals($expected, $divergent);

	}

	/**
	 * Le cas qui a motivé la règle : un avoir d'achat appelle une entrée d'argent, qu'il porte son
	 * type ou son signe, là où la facture qu'il annule appelle une sortie.
	 */
	public function testACreditNoteReversesItsDocument(): void {

		$this->assertFalse(self::getInvoicing(Invoicing::IN, 380, 100.0)->isIncomingFlow(), 'une facture d\'achat fait sortir l\'argent');
		$this->assertTrue(self::getInvoicing(Invoicing::IN, 381, 100.0)->isIncomingFlow(), 'un avoir d\'achat typé le fait rentrer');
		$this->assertTrue(self::getInvoicing(Invoicing::IN, 380, -100.0)->isIncomingFlow(), 'un avoir d\'achat mal typé le fait rentrer aussi');

		$this->assertTrue(self::getInvoicing(Invoicing::OUT, 380, 100.0)->isIncomingFlow(), 'une facture de vente fait rentrer l\'argent');
		$this->assertFalse(self::getInvoicing(Invoicing::OUT, 381, 100.0)->isIncomingFlow(), 'un avoir de vente le fait sortir');
		$this->assertFalse(self::getInvoicing(Invoicing::OUT, 380, -100.0)->isIncomingFlow(), 'un avoir de vente mal typé le fait sortir aussi');

	}

	/**
	 * Un type qui est à la fois auto-facturé et avoir inverse deux fois : 261 est dans les deux
	 * listes, et le rôle qu'il retourne se combine au renversement de l'avoir.
	 */
	public function testASelfBilledCreditNoteReversesTwice(): void {

		// Reçue, donc émise par nous : le rôle est la vente, l'avoir le renverse
		$this->assertFalse(self::getInvoicing(Invoicing::IN, 261, 100.0)->isIncomingFlow());
		$this->assertTrue(self::getInvoicing(Invoicing::OUT, 261, 100.0)->isIncomingFlow());

	}

	/**
	 * L'expression ne classe pas la ligne d'une jointure gauche restée vide : elle rend NULL, donc
	 * ni un sens ni son contraire, et un WHERE l'écarte des deux côtés.
	 */
	public function testAMissingInvoiceHasNoFlow(): void {

		$flows = $this->getFlows(InvoicingLib::getIncomingFlowExpression());

		$this->assertEquals(NULL, $flows['absent']);

		$sql = 'SELECT '.InvoicingLib::getIncomingFlowExpression().' AS incoming, NOT '.InvoicingLib::getIncomingFlowExpression().' AS outgoing'
			.' FROM (SELECT NULL AS id, NULL AS direction, NULL AS type, NULL AS priceIncludingVat) t';

		$row = new \Database('payment')->select($sql)->fetchAll()[0];

		$this->assertEquals(NULL, $row['incoming']);
		$this->assertEquals(NULL, $row['outgoing'], 'la négation ne rattrape pas la ligne absente');

	}

	/**
	 * L'alias part dans le SQL sans échappement : ce contrôle vérifie qu'il refuse au lieu de laisser
	 * passer, la validation étant déléguée à getRoleExpression() avant toute concaténation.
	 */
	public function testAnUnexpectedAliasIsRefused(): void {

		try {
			InvoicingLib::getIncomingFlowExpression('m8 OR 1=1 -- ');
			$this->assertTrue(FALSE, 'un alias inattendu doit échouer');
		} catch(\Exception) {
			$this->assertTrue(TRUE);
		}

		foreach(['', 'm4', 'm8'] as $alias) {
			$this->assertTrue(str_contains(InvoicingLib::getIncomingFlowExpression($alias), 'priceIncludingVat'));
		}

	}

}
?>
