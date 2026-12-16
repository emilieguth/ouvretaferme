<?php
namespace bank;

/**
 * Détection du moyen de paiement à partir du libellé d'un mouvement bancaire
 * (`bank\MethodLib::getByText()`, utilisée par les imports OFX et Enable Banking).
 *
 * Test purement unitaire : aucune base, la collection des moyens de paiement est construite à la main.
 *
 * Lancement : dev/test package=bank file=Method
 */
class MethodTest extends \Test {

	private function getMethods(): \Collection {

		$cMethod = new \Collection();
		$id = 1;

		foreach([
			\payment\MethodLib::ONLINE_CARD,
			\payment\MethodLib::CASH,
			\payment\MethodLib::CHECK,
			\payment\MethodLib::CARD,
			\payment\MethodLib::DIRECT_DEBIT,
			\payment\MethodLib::TRANSFER,
			\payment\MethodLib::BILL_EXCHANGE,
		] as $fqn) {
			$cMethod[] = new \payment\Method(['id' => $id++, 'fqn' => $fqn, 'name' => $fqn]);
		}

		return $cMethod;

	}

	private function assertMethod(?string $fqn, string $text, ?string $message = NULL): void {

		$eMethod = MethodLib::getByText($text, $this->getMethods());

		$this->assertEquals($fqn, $eMethod->empty() ? NULL : $eMethod['fqn'], $message ?? $text);

	}

	/**
	 * Les libellés bancaires sont presque toujours abrégés : sur une structure réelle, 315 des 319
	 * mouvements dont le libellé commence par « vir » ne contiennent pas le mot « virement ».
	 */
	public function testDetectsAbbreviatedLabels(): void {

		$this->assertMethod(\payment\MethodLib::TRANSFER, 'Vir inst gab 88 Petits dejeuners');
		$this->assertMethod(\payment\MethodLib::TRANSFER, 'Vir inst s.a.s. mareme');
		$this->assertMethod(\payment\MethodLib::TRANSFER, 'VIR SEPA RECU');

	}

	public function testDetectsUsualLabels(): void {

		$this->assertMethod(\payment\MethodLib::TRANSFER, 'VIR SEPA RECU /DE MME MARTIN');
		$this->assertMethod(\payment\MethodLib::TRANSFER, 'Virement en votre faveur');
		$this->assertMethod(\payment\MethodLib::DIRECT_DEBIT, 'PRLV SEPA EDF');
		$this->assertMethod(\payment\MethodLib::CHECK, 'REMISE CHEQUE N 4512');
		$this->assertMethod(\payment\MethodLib::CHECK, 'Paiement par chèque');
		$this->assertMethod(\payment\MethodLib::CARD, 'PAIEMENT PAR CARTE 12/03');
		$this->assertMethod(\payment\MethodLib::CASH, 'RETRAIT DAB 15/04');
		$this->assertMethod(\payment\MethodLib::CASH, 'VRST ESPECES AGENCE');
		$this->assertMethod(\payment\MethodLib::ONLINE_CARD, 'STRIPE PAYOUT');
		$this->assertMethod(\payment\MethodLib::BILL_EXCHANGE, 'Effet de commerce 12');

	}

	/**
	 * Les motifs sont écrits en syntaxe LIKE, donc ancrés au début du libellé côté SQL. Traduits en
	 * expression régulière sans frontière de mot, ils se reconnaissaient au milieu de n'importe quel
	 * mot — un tiers nommé « Descartes » ou « Servier » suffisait à inventer un moyen de paiement.
	 */
	public function testIgnoresMatchesInsideWords(): void {

		$this->assertMethod(NULL, 'ACHAT SARL DESCARTES');
		$this->assertMethod(NULL, 'ABONNEMENT SERVIR PLUS');
		$this->assertMethod(NULL, 'REMBOURSEMENT ASSURANCE');
		$this->assertMethod(NULL, 'FACTURE MOUVEMENT SOUVENIRS');

		// Limite assumée : un mot qui *commence* par le motif reste reconnu, la frontière ne peut
		// pas être posée en fin de fragment (cf. bank\MethodLib::getPattern()).
		$this->assertMethod(\payment\MethodLib::CARD, 'FACTURE CARTERIE DU MOULIN');

	}

	/**
	 * La comparaison est désaccentuée : un libellé sans accent doit reconnaître un motif accentué,
	 * et réciproquement.
	 */
	public function testIgnoresAccentsAndCase(): void {

		$this->assertMethod(\payment\MethodLib::CHECK, 'PAIEMENT PAR CHEQUE');
		$this->assertMethod(\payment\MethodLib::CHECK, 'paiement par chèque');
		$this->assertMethod(\payment\MethodLib::DIRECT_DEBIT, 'PRELEVEMENT MUTUELLE');
		$this->assertMethod(\payment\MethodLib::DIRECT_DEBIT, 'Prélèvement mutuelle');
		$this->assertMethod(\payment\MethodLib::CASH, 'DEPOT ESPÈCES');

	}

	/**
	 * Les motifs tronqués doivent continuer à reconnaître le mot complet : pas de frontière de mot
	 * en fin de fragment.
	 */
	public function testMatchesTruncatedSchemes(): void {

		$this->assertMethod(\payment\MethodLib::CHECK, 'REM CHQ 12');
		$this->assertMethod(\payment\MethodLib::CHECK, 'REMISE CHEQUES');

	}

	/**
	 * Le `LIKE` du cahier de caisse (`cash\SuggestionLib::getForCashflow()`) lit les mêmes motifs que
	 * l'expression régulière, qui ne s'ancre jamais en fin de libellé : un motif sans `%` final ancre le
	 * seul `LIKE`, et un libellé reconnu ici n'est alors jamais proposé au cahier.
	 */
	public function testEverySchemeIsOpenAtTheEnd(): void {

		foreach(MethodLib::SCHEMES as $fqn => $schemes) {

			foreach($schemes as $scheme) {
				$this->assertTrue(str_ends_with($scheme, '%'), 'le motif '.$scheme.' ('.$fqn.') finit par %');
			}

		}

	}

	/**
	 * La carte s'écrit « CB » sur la plupart des relevés, et le mot « carte » n'y figure alors nulle
	 * part. Le numéro masqué du relevé (`CB****1234`) colle l'abréviation au caractère suivant : la
	 * frontière de mot se pose devant `cb`, jamais derrière, et `sncb` ne doit rien déclencher.
	 */
	public function testDetectsCardAbbreviation(): void {

		$this->assertMethod(\payment\MethodLib::CARD, 'CB N 1234 MON BRICO 12/09');
		$this->assertMethod(\payment\MethodLib::CARD, 'REMISE CB 0000000001');
		$this->assertMethod(\payment\MethodLib::CARD, 'COM CB 0000000001');
		$this->assertMethod(\payment\MethodLib::CARD, '280626 CB****1234 BOULANGERIE');

		$this->assertMethod(NULL, 'NMBS SNCB WEBAPP BRUSSEL');

		// Le prélèvement reste prioritaire : sa référence porte « cb » collée à ses chiffres
		$this->assertMethod(\payment\MethodLib::DIRECT_DEBIT, 'PRLV SEPA ORANGE EPCB202310124370183');

	}

	public function testFallsBackWhenNothingMatches(): void {

		$this->assertMethod(NULL, '');
		$this->assertMethod(NULL, 'FACTURE 2026-014');

	}

	/**
	 * Un moyen de paiement absent de la structure ne doit pas interrompre la détection : les motifs
	 * suivants gardent leur chance.
	 */
	public function testSkipsMethodsMissingFromStructure(): void {

		$cMethod = new \Collection([
			new \payment\Method(['id' => 1, 'fqn' => \payment\MethodLib::CARD, 'name' => 'Carte']),
		]);

		$eMethod = MethodLib::getByText('VIR SEPA CARTE ZEN', $cMethod);

		$this->assertEquals(\payment\MethodLib::CARD, $eMethod['fqn'], 'le virement est prioritaire mais absent de la structure, la carte doit être retenue');

	}

	/**
	 * La lecture du libellé rend tous les moyens reconnus, par priorité : c'est ce que consomme
	 * `preaccounting\SuggestionLib` quand elle n'a pas de collection de moyens sous la main.
	 */
	public function testReturnsFqnsByPriority(): void {

		// `%carte%` est le motif le plus générique : il ne passe qu'après les moyens plus explicites
		$this->assertEquals([\payment\MethodLib::TRANSFER, \payment\MethodLib::CARD], MethodLib::getFqnsByText('VIR SEPA CARTE ZEN'));
		$this->assertEquals([\payment\MethodLib::TRANSFER], MethodLib::getFqnsByText('Vir inst gab 88'));
		$this->assertEquals([], MethodLib::getFqnsByText('Biovair fa18 Vg61403a074rmf01'));

	}

}
