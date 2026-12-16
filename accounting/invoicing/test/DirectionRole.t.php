<?php
namespace invoicing;

/**
 * Verrouille l'unique écriture SQL du rôle commercial, InvoicingLib::getRoleExpression(), et son
 * accord avec la seule écriture PHP, Invoicing::isSeller().
 *
 * Le lot qui l'a introduite a supprimé six recopies de la règle. Ce qui interdit qu'une septième
 * réapparaisse n'est pas une convention mais ce test : il compare les deux formes sur tout l'espace
 * d'états, et vérifie que l'expression rend la même chose dans ses deux orientations d'écriture.
 *
 * ⚠️ Le parc ne porte aucune facture auto-facturée ni aucune direction NULL : tous les cas ci-dessous
 * sont fabriqués, et la règle n'a jamais été éprouvée sur une donnée réelle.
 *
 * Lancement : dev/test package=invoicing file=DirectionRole
 */
class DirectionRoleTest extends \Test {

	// Les trois valeurs que direction peut prendre, la colonne étant ?enum(IN, OUT)
	const DIRECTIONS = [Invoicing::IN, Invoicing::OUT, NULL];

	// Un type ordinaire, un type auto-facturé, et l'absence de type : type est ?int16
	const TYPES = [380, 389, NULL];

	/**
	 * Le rôle rendu par une expression, pour chaque cas de l'espace d'états.
	 *
	 * Les lignes sont fabriquées dans un UNION plutôt qu'écrites : l'expression ne lit que trois
	 * colonnes, aucune table n'est nécessaire pour l'évaluer, et rien n'est écrit en base. La
	 * connexion est celle de la base unique, `invoicing` n'étant joignable qu'après avoir connecté
	 * une structure — ce que l'évaluation ne demande pas.
	 *
	 * @return array<string, ?string> indexé « direction|type », plus « absent » pour la ligne d'une
	 *                                jointure gauche sans facture en face
	 */
	private function getRoles(string $expression): array {

		$rows = [];

		foreach(self::DIRECTIONS as $direction) {

			foreach(self::TYPES as $type) {

				$rows[] = 'SELECT "'.($direction ?? 'NULL').'|'.($type ?? 'NULL').'" AS cas, 1 AS id, '
					.($direction === NULL ? 'NULL' : '"'.$direction.'"').' AS direction, '
					.($type === NULL ? 'NULL' : $type).' AS type';

			}

		}

		// Une jointure gauche sans ligne à droite : toutes les colonnes sont nulles, id compris
		$rows[] = 'SELECT "absent" AS cas, NULL AS id, NULL AS direction, NULL AS type';

		$sql = 'SELECT cas, '.$expression.' AS role FROM ('.implode(' UNION ALL ', $rows).') t';

		$roles = [];

		foreach(new \Database('payment')->select($sql)->fetchAll() as $row) {
			$roles[$row['cas']] = $row['role'];
		}

		return $roles;

	}

	/**
	 * L'expression écrite dans l'orientation inverse : le prédicat interne répond « est-ce un achat »
	 * et les deux réponses sont permutées.
	 *
	 * Elle sert de témoin. Écrite naïvement, avec un seul IF, les deux orientations divergent sur les
	 * cas nuls, parce que IF(NULL, a, b) rend b : la règle dépendrait alors du sens de rédaction.
	 */
	private function getRoleExpressionReversed(): string {

		$selfBilled = implode(', ', InvoicingSetting::SELF_BILLED_TYPE_CODES);

		$isBuyer = '(direction = "'.Invoicing::IN.'" AND (type IS NULL OR type NOT IN ('.$selfBilled.')))'
			.' OR (direction = "'.Invoicing::OUT.'" AND type IN ('.$selfBilled.'))';

		return 'IF(id IS NULL, NULL, IF(direction IS NULL, "'.Invoicing::IN.'", IF('.$isBuyer.', "'.Invoicing::IN.'", "'.Invoicing::OUT.'")))';

	}

	public function testTheTwoOrientationsAgreeOnEveryCase(): void {

		$roles = $this->getRoles(InvoicingLib::getRoleExpression());

		$this->assertEquals(10, count($roles), 'les trois directions par les trois types, plus la ligne sans facture');
		$this->assertEquals($roles, $this->getRoles($this->getRoleExpressionReversed()), "l'expression rend la même chose dans ses deux orientations");

	}

	/**
	 * Le témoin sait diverger : sans les deux cas posés en clair, les deux orientations ne rendent
	 * plus la même chose. Sans ce contrôle, l'égalité ci-dessus pourrait tenir par hasard.
	 */
	public function testTheNaiveFormWouldDiverge(): void {

		$selfBilled = implode(', ', InvoicingSetting::SELF_BILLED_TYPE_CODES);

		$isSeller = '(direction = "'.Invoicing::OUT.'" AND (type IS NULL OR type NOT IN ('.$selfBilled.')))'
			.' OR (direction = "'.Invoicing::IN.'" AND type IN ('.$selfBilled.'))';
		$isBuyer = '(direction = "'.Invoicing::IN.'" AND (type IS NULL OR type NOT IN ('.$selfBilled.')))'
			.' OR (direction = "'.Invoicing::OUT.'" AND type IN ('.$selfBilled.'))';

		$naive = $this->getRoles('IF('.$isSeller.', "'.Invoicing::OUT.'", "'.Invoicing::IN.'")');
		$naiveReversed = $this->getRoles('IF('.$isBuyer.', "'.Invoicing::IN.'", "'.Invoicing::OUT.'")');

		$divergent = array_keys(array_diff_assoc($naive, $naiveReversed));

		// Les quatre cas nuls : les trois directions absentes et la ligne sans facture
		$this->assertEquals(['NULL|380', 'NULL|389', 'NULL|NULL', 'absent'], $divergent);

	}

	public function testTheSqlAgreesWithTheElement(): void {

		$roles = $this->getRoles(InvoicingLib::getRoleExpression());

		foreach(self::DIRECTIONS as $direction) {

			foreach(self::TYPES as $type) {

				$eInvoicing = new Invoicing(['direction' => $direction, 'type' => $type]);
				$expected = $eInvoicing->isSeller() ? Invoicing::OUT : Invoicing::IN;

				$this->assertEquals(
					$expected,
					$roles[($direction ?? 'NULL').'|'.($type ?? 'NULL')],
					'direction='.($direction ?? 'NULL').' type='.($type ?? 'NULL')
				);

			}

		}

	}

	/**
	 * Les deux cas qui exercent la garde faisant passer le test : direction renseignée, type absent.
	 *
	 * Ils concordent, mais seulement parce que chaque prédicat porte son « type IS NULL OR type NOT
	 * IN … ». Écrit sans cette garde — la rédaction symétrique, celle qui paraît évidente — ils
	 * divergeraient. Un contrôle qui n'exerce jamais ce qui le fait passer prouve moins qu'il n'en a
	 * l'air.
	 */
	public function testATypelessInvoiceFollowsItsDirection(): void {

		$roles = $this->getRoles(InvoicingLib::getRoleExpression());
		$rolesReversed = $this->getRoles($this->getRoleExpressionReversed());

		$this->assertEquals(Invoicing::IN, $roles[Invoicing::IN.'|NULL']);
		$this->assertEquals(Invoicing::OUT, $roles[Invoicing::OUT.'|NULL']);

		$this->assertEquals($roles[Invoicing::IN.'|NULL'], $rolesReversed[Invoicing::IN.'|NULL']);
		$this->assertEquals($roles[Invoicing::OUT.'|NULL'], $rolesReversed[Invoicing::OUT.'|NULL']);

	}

	public function testSelfBillingInvertsTheRole(): void {

		$roles = $this->getRoles(InvoicingLib::getRoleExpression());

		// Une facture auto-facturée est émise par l'acheteur : le rôle est l'inverse du flux
		$this->assertEquals(Invoicing::OUT, $roles[Invoicing::IN.'|389']);
		$this->assertEquals(Invoicing::IN, $roles[Invoicing::OUT.'|389']);

	}

	/**
	 * Les deux paramètres partent dans le SQL sans échappement : ils sont bornés, et ce contrôle
	 * vérifie qu'ils refusent au lieu de laisser passer.
	 */
	public function testAnUnexpectedArgumentIsRefused(): void {

		try {
			InvoicingLib::getDirectionCondition('in" OR "1"="1');
			$this->assertTrue(FALSE, 'une direction inattendue doit échouer');
		} catch(\UnhandledMatchError) {
			$this->assertTrue(TRUE);
		}

		try {
			InvoicingLib::getRoleExpression('m8 OR 1=1 -- ');
			$this->assertTrue(FALSE, 'un alias inattendu doit échouer');
		} catch(\Exception) {
			$this->assertTrue(TRUE);
		}

		// Et les trois formes que les appelants emploient réellement sont acceptées
		foreach(['', 'm4', 'm8'] as $alias) {
			$this->assertTrue(InvoicingLib::getRoleExpression($alias) !== '');
		}

	}

	public function testAMissingDirectionIsAPurchase(): void {

		$roles = $this->getRoles(InvoicingLib::getRoleExpression());

		// Sans direction, isSeller() ne peut être vrai dans aucune de ses deux branches, qui
		// comparent toutes deux une égalité. Le SQL doit répondre la même chose.
		foreach(self::TYPES as $type) {
			$this->assertEquals(Invoicing::IN, $roles['NULL|'.($type ?? 'NULL')], 'type='.($type ?? 'NULL'));
		}

	}

	/**
	 * Le contrat de recette : aucune facture dans zéro écran, aucune dans deux. La ligne sans facture
	 * en est exclue, l'expression ne se prononçant pas sur elle.
	 */
	public function testEveryInvoiceBelongsToExactlyOneScreen(): void {

		$roles = $this->getRoles(InvoicingLib::getRoleExpression());

		$this->assertEquals(NULL, $roles['absent']);

		unset($roles['absent']);

		// Neuf et non dix : la ligne sans facture vient d'être retirée, l'expression ne la classant pas
		$this->assertEquals(9, count($roles));

		foreach($roles as $cas => $role) {
			$this->assertTrue(($role === Invoicing::IN) !== ($role === Invoicing::OUT), $cas.' doit être sur un écran et un seul');
		}

	}

}
?>
