<?php
namespace bank;

/**
 * La liste des opérations découpe le libellé en un titre, le tiers, un motif, ce que l'opération paie, et
 * un contexte, la nature puis les références (`MemoLib::split()`).
 *
 * La découpe ne lit que l'opération qu'on lui passe : les libellés sont fictifs et rien n'est lu en base.
 * Ils reprennent la forme de ceux des banques relevées, un cas par forme.
 *
 * Lancement : dev/test package=bank file=Memo
 */
class MemoTest extends \Test {

	private function split(?string $memo, ?string $name = NULL, ?array $remittance = NULL, ?string $transactionCode = NULL, string $structureName = ''): array {

		return MemoLib::split(new Cashflow([
			'memo' => $memo,
			'name' => $name,
			'remittance' => $remittance,
			'transactionCode' => $transactionCode,
		]), [$structureName]);

	}

	/** Un relevé OFX garde son libellé en une ligne, et son `name` n'est que le début du libellé. */
	public function testOneLineMemo(): void {

		$this->assertEquals(['Biocoop Riom', 'directDebit', 'fact 2026-12', []], $this->split('prlv sepa biocoop riom fact 2026-12', 'PRLV SEPA BIOCOOP'));

	}

	/** En casse mêlée, une capitale ouvre le motif dans un libellé OFX, et un prénom dans une ligne d'Enable Banking. */
	public function testMixedCase(): void {

		$this->assertEquals(['Anatole Martin', 'transfer', 'Panier semaine', []], $this->split('Vir anatole martin Panier semaine'));
		$this->assertEquals(['Anatole Martin', 'transfer', 'Panier 43', []], $this->split('vir anatole martin panier 43', NULL, ['VIR Anatole Martin', 'Panier 43']));

	}

	/** Les lignes d'Enable Banking : la première porte nature et tiers, une ligne répétée ne se lit qu'une fois. */
	public function testRemittanceLines(): void {

		$this->assertEquals(['Biocoop', 'directDebit', 'FACTURE 12', []], $this->split('prlv sepa biocoop facture 12 facture 12', NULL, ['PRLV SEPA BIOCOOP', 'FACTURE 12', 'FACTURE 12']));
		$this->assertEquals(['Biocoop', 'transferIn', '', ['REF T194.26']], $this->split('virement en votre faveur biocoop ref t194.26 t194.26', NULL, ['VIREMENT EN VOTRE FAVEUR BIOCOOP', 'REF T194.26', 'T194.26']));

	}

	/** Le motif d'un virement suit le tiers sur sa ligne, une fois même quand la banque le répète. */
	public function testMotif(): void {

		$this->assertEquals(['Anatole Martin', 'transferOut', 'Graines', []], $this->split(NULL, NULL, ['VIREMENT EMIS VIR INST vers Anatole Martin', 'Graines', 'Graines']));
		$this->assertEquals(['Ecopole Exemple', 'transfer', 'F2026-0012', ['MPETE']], $this->split(NULL, NULL, ['VIR ECOPOLE EXEMPLE', 'F2026-0012', 'MPETE']));

		// Une suite de numéros où traîne un mot reste une référence
		$this->assertEquals(['Energie Exemple', 'directDebit', '', ['99285 2 ANATOLE 992']], $this->split(NULL, NULL, ['PRELEVEMENT ENERGIE EXEMPLE', '99285 2 ANATOLE 992']));

	}

	/** Le nom que la banque donne fait le titre, et celui que le libellé répète ne revient pas dans le contexte. */
	public function testCounterpartyName(): void {

		$this->assertEquals(['Des Exemples', 'transfer', 'Panier semaine 43', []], $this->split('vir inst gaec des exemples panier semaine 43', 'GAEC DES EXEMPLES', ['VIR INST GAEC DES EXEMPLES', 'Panier semaine 43']));

		// Un nom lu dans le libellé qui n'est pas celui de la banque reste dans le contexte, jamais en motif
		$this->assertEquals(['Anatole Martin', 'transfer', 'Panier', ['Biocoop']], $this->split('vir biocoop', 'Anatole Martin', ['VIR BIOCOOP', 'Panier']));

	}

	/** Le tiers que le titre porte déjà sort du motif, en tête comme en fin. */
	public function testTiersInMotif(): void {

		$this->assertEquals(['Anatole Martin', 'transferIn', '', []], $this->split(NULL, NULL, ['VIREMENT EN VOTRE FAVEUR VIR INST de ANATOLE MARTIN', 'Virement de Anatole MARTIN']));
		$this->assertEquals(['Anatole Martin', 'transfer', 'Panier octobre', []], $this->split(NULL, NULL, ['VIR SEPA ANATOLE MARTIN', 'Panier octobre Anatole Martin']));
		$this->assertEquals(['Anatole Martin', 'transferOut', 'Compte courant', []], $this->split(NULL, NULL, ['VIREMENT EMIS VIR INST vers Anatole Martin', 'Compte courant anatole']));

		// Le donneur d'ordre redit sur sa ligne complète le tiers que la première a coupé
		$this->assertEquals(['P Martin Ou Mme C Durand', 'transfer', '', []], $this->split(NULL, NULL, ['VIR INST M P MARTIN OU M', 'VIR DE M P MARTIN OU MME C DURAND']));

	}

	/** Les étiquettes de Hello Bank : le tiers, le motif puis la référence, quel que soit l'ordre de la banque. */
	public function testTaggedFields(): void {

		$this->assertEquals(['Anatole Martin', 'transferIn', 'PANIER DE LEGUMES', ['FACT 12']], $this->split(NULL, NULL, ['VIR SEPA RECU /DE M ANATOLE MARTIN /REF FACT 12 /MOTIF PANIER DE LEGUMES']));
		$this->assertEquals(['La Ferme Des Exemples', 'transferIn', '', []], $this->split(NULL, NULL, ['VIR SEPA INST RECU /DE S.A.R.L. LA FERME DES EXEMPLES /REF NOTPROVIDED /MOTIF']));

	}

	/** Les champs d'un prélèvement mis bout à bout : l'objet et la référence se lisent, le créancier et le mandat non. */
	public function testDirectDebitFields(): void {

		$this->assertEquals(
			['Assurance Exemple', 'directDebit', 'COTISATION CONTRAT 12', ['000696717936908']],
			$this->split(NULL, NULL, ['PRLV SEPA ASSURANCE EXEMPLE ECH/310726 ID EMETTEUR/FR00ZZZ000000 MDT/0000000000000000014278 REF/000696717936908 LIB/COTISATION CONTRAT 12'])
		);

	}

	/** La nature seule sur la première ligne, le tiers entier sur la suivante. */
	public function testNatureThenTiers(): void {

		$this->assertEquals(['Anatole Martin', 'transferIn', 'Panier octobre', []], $this->split(NULL, NULL, ['VIREMENT INSTANTANE DE', 'MR ANATOLE MARTIN', 'Panier octobre']));
		$this->assertEquals(['Anatole Henri Martin Durand', 'transferOut', '', ['REFERENCE : 0226282600050240']], $this->split(NULL, NULL, ['VIREMENT PERMANENT POUR', 'MR ANATOLE HENRI MARTIN DURAND', 'COMPTE FR7530001007941234567890185', 'REFERENCE : 0226282600050240']));

	}

	/** Un paiement par carte : le commerçant fait le titre, la date le contexte, la ville sans motif. */
	public function testCard(): void {

		// La date et le numéro de carte sur une ligne, le commerçant et la ville sur la suivante, puis le montant
		$this->assertEquals(['Boulangerie Martin', 'card', '', ['05/10/26', 'Carte ****1234']], $this->split(NULL, NULL, ['051026 CB****1234', 'BOULANGERIE MARTIN    FR RIOM', '12,40EUR 1 EURO = 1,000000']));

		// La ville après la nature, le commerçant sur la ligne que le numéro de carte ferme
		$this->assertEquals(['Boulangerie Martin', 'card', '', ['RIOM', 'Carte 1234']], $this->split(NULL, NULL, ['PAIEMENT CB 2610 RIOM', 'BOULANGERIE MARTIN CARTE 1234']));

		// La date d'un paiement, le numéro de carte masqué
		$this->assertEquals(['Boulangerie', 'card', '', ['23/10/26', 'Carte 000000******8']], $this->split(NULL, NULL, ['CB BOULANGERIE FACT 231026 000000******8']));
		$this->assertEquals(['Marcel & Fils', 'card', '', ['22/10/26', 'Carte *1234']], $this->split(NULL, NULL, ['CARTE 22/10/26 MARCEL & FILS CB*1234']));

		// Une civilité ouvre le nom d'une personne, pas celui d'un commerçant
		$this->assertEquals(['Mr Bricolage Riom', 'card', '', ['01/10/26', 'Carte 1234XXXXXXXX5678']], $this->split(NULL, NULL, ['FACTURE CARTE DU 011026 MR BRICOLAGE RIOM CARTE 1234XXXXXXXX5678']));

	}

	/** Le nom de la structure, entier ou coupé par la banque, sort des références. */
	public function testStructureName(): void {

		$this->assertEquals(['Energie Exemple', 'directDebit', '', ['Ref 123456']], $this->split(NULL, NULL, ['PRELEVEMENT ENERGIE EXEMPLE', 'GAEC LES JARDINS DES EXE Ref 123456'], NULL, 'Jardins des Exemples'));

	}

	/**
	 * L'identifiant de créancier et l'IBAN sortent du contexte. La référence de l'opération reste, même longue :
	 * c'est elle que la banque et le tiers retrouvent.
	 */
	public function testBankCodes(): void {

		$this->assertEquals(['Msa Exemple', 'directDebit', 'DSN SEPT 2026', ['OP20261028003353EN6300230362451350S', 'MD24082W630072562']], $this->split(NULL, NULL, ['PRLV SEPA MSA EXEMPLE', 'DSN SEPT 2026', 'OP20261028003353EN6300230362451350S', 'MD24082W630072562', 'FR49ZZZ000001']));
		$this->assertEquals(['Edf Exemple', 'directDebit', '', ['MD000123']], $this->split(NULL, NULL, ['PRLV SEPA EDF EXEMPLE', 'MD000123', 'FR49EXE000001']));
		$this->assertEquals(['Edf Exemple', 'directDebit', '', ['MD000123', 'FR50EXE000001']], $this->split(NULL, NULL, ['PRLV SEPA EDF EXEMPLE', 'MD000123', 'FR50EXE000001']));
		$this->assertEquals(['', 'cardDeposit', '', ['00478 NB0017 TPE294887201']], $this->split(NULL, NULL, ['REMCB00478 NB0017 TPE294887201']));
		$this->assertEquals(['', 'check', '', ['6014636']], $this->split(NULL, NULL, ['CHEQUE EMIS 6014636/0000000/000000000']));
		$this->assertEquals(['P Martin Ou Mme C Durand', 'transfer', '', ['CK3W26282M064621']], $this->split(NULL, NULL, ['VIR INST M P MARTIN OU M', 'CK3W26282M064621', 'VIR DE M P MARTIN OU MME C DURAND']));

	}

	/** Les frais et les cotisations se lisent jusqu'au premier nombre, sans nature redite dessous. */
	public function testBankLine(): void {

		$this->assertEquals(['Frais Arrete Au', NULL, '', ['30/09/26']], $this->split(NULL, NULL, ['FRAIS ARRETE AU 30/09/26', 'DE VOTRE COMPTE']));
		$this->assertEquals(['Cotisation Offre Exemple', NULL, 'Facture N°123456', []], $this->split(NULL, NULL, ['COTISATION Offre Exemple', 'Facture N°123456']));

		// Sans mot avant le premier nombre, la nature reste
		$this->assertEquals(['', 'fees', '', ['00326 NB0003 TPE294887201']], $this->split(NULL, NULL, ['COMCB00326 NB0003 TPE294887201']));

	}

	/** Sans tiers, la nature passe en titre : le titre reste vide et les références suivent. */
	public function testNatureWithoutName(): void {

		$this->assertEquals(['', 'check', '', ['1234567']], $this->split('cheque n° 1234567'));

	}

	/** Les mots que la banque écrit entre la nature et le tiers ne deviennent jamais le titre. */
	public function testNatureLinks(): void {

		$this->assertEquals(['', 'check', '', ['6014641']], $this->split('Cheque emis 6014641'));
		$this->assertEquals(['Anatole Martin', 'transferIn', '', []], $this->split('vir sepa inst recu de anatole martin'));
		$this->assertEquals(['Biocoop', 'directDebit', '', []], $this->split('prélèvement - biocoop'));
		$this->assertEquals(['', 'checkDeposit', '', ['1234567']], $this->split('remise de chèque remise cheque 1234567'));
		$this->assertEquals(['St Amant', 'withdrawal', '', ['170448']], $this->split(NULL, NULL, ["RETRAIT D'ESPECES ST AMANT 170448"]));

	}

	/** Une nature seule sur sa ligne est reconnue. */
	public function testNatureAlone(): void {

		$this->assertEquals(['', 'loanRepayment', '', []], $this->split('ECHEANCE PRET', NULL, ['ECHEANCE PRET']));
		$this->assertEquals(['', 'check', '', []], $this->split('cheque'));

	}

	/** Le « de » qui suit une forme juridique part avec elle. */
	public function testLegalFormWithDe(): void {

		$this->assertEquals(['La Ferme', 'transferOut', '', []], $this->split('virement emis sarl de la ferme'));

	}

	/** Un relevé dont le libellé tient en un caractère a mis le libellé dans `name`, qui se découpe à sa place. */
	public function testOneCharacterMemo(): void {

		$this->assertEquals(['Biocoop', 'card', '', ['Carte X1234']], $this->split('.', 'CARTE X1234 BIOCOOP'));

	}

	/** Sans tiers, le motif écrit après la nature fait le titre, ses références et ses sigles en capitales. */
	public function testMotifWithoutName(): void {

		$this->assertEquals(['FA-2026-425 S.A.S. La Fournée', 'transfer', '', []], $this->split('vir fa-2026-425 s.a.s. la fournée'));
		$this->assertEquals(['Facture Maison Dupont 2026-10', 'directDebit', '', []], $this->split('prlv sepa facture maison dupont 2026-10'));

		// Le numéro de mandat d'un prélèvement et la date d'un paiement par carte précèdent le tiers
		$this->assertEquals(['Maison Dupont', 'directDebit', '', ['1234567']], $this->split('prlv sepa 1234567 maison dupont'));
		$this->assertEquals(['Boulangerie Martin', 'card', '', ['29/10/26', 'Carte *1234']], $this->split('CARTE 29/10/26 BOULANGERIE MARTIN CB*1234', NULL, ['CARTE 29/10/26 BOULANGERIE MARTIN CB*1234']));

		// Un numéro, une date et les mots d'une échéance ne disent pas à quoi se rapporte l'opération
		$this->assertEquals(['', 'loanRepayment', '', ['12345678901 12/10/26 INTERETS']], $this->split('ECHEANCE PRET 12345678901 12/10/26 INTERETS', NULL, ['ECHEANCE PRET 12345678901 12/10/26 INTERETS']));
		$this->assertEquals(['', 'loanRepayment', '', ['123,45 INT. 6,78E']], $this->split('ECHEANCE PRET DONT CAP 123,45 INT. 6,78E', NULL, ['ECHEANCE PRET DONT CAP 123,45 INT. 6,78E']));

	}

	/** Un libellé dont la nature n'est pas reconnue reste entier en titre. */
	public function testUnknownNature(): void {

		$this->assertEquals(['Money Added From Anatole', NULL, '', []], $this->split('money added from anatole', NULL, ['Money added from Anatole']));

	}

	/** Sans nature dans le libellé, un code d'opération qui se lit sans la banque la donne ; un code numérique, non. */
	public function testTransactionCode(): void {

		$this->assertEquals(['Boulangerie Martin', 'card', '', []], $this->split('boulangerie martin', NULL, ['Boulangerie Martin'], 'Card.food_and_grocery'));
		$this->assertEquals(['Anatole Martin', 'transfer', '', []], $this->split('anatole martin', 'Anatole Martin', ['Anatole Martin'], 'TRANSFER'));
		$this->assertEquals(['Anatole Martin', NULL, '', []], $this->split('anatole martin', 'Anatole Martin', ['Anatole Martin'], '05'));

		// Le libellé l'emporte sur le code
		$this->assertEquals(['Biocoop', 'directDebit', '', []], $this->split('prlv sepa biocoop', NULL, ['PRLV SEPA BIOCOOP'], 'TRANSFER'));

	}

	/** Une opération sans libellé prend le nom de la contrepartie, et sans l'un ni l'autre reste vide. */
	public function testEmptyMemo(): void {

		$this->assertEquals(['Biocoop', NULL, '', []], $this->split('', 'BIOCOOP'));
		$this->assertEquals(['', NULL, '', []], $this->split(NULL));

	}

	/** Une commission se lit jusqu'à son premier nombre, sans nature : la ligne la dit déjà. */
	public function testCommission(): void {

		$this->assertEquals(['Commission Carte', NULL, '', ['9999999']], $this->split('commission carte 9999999'));

	}

	/** Une forme juridique qui suit le tiers n'est pas ce que l'opération paie. */
	public function testLegalFormAfterTiers(): void {

		$this->assertEquals(['Bricomarche', 'transfer', '', []], $this->split(NULL, NULL, ['VIR SEPA BRICOMARCHE SARL', 'SARL']));

	}

	/** « CARTE 2026 » hors d'un paiement par carte est une année, pas le numéro d'une carte. */
	public function testCardWordOutsideCard(): void {

		$this->assertEquals(['Association Amap', 'transfer', 'ADHESION CARTE 2026', []], $this->split(NULL, NULL, ['VIR SEPA ASSOCIATION AMAP', 'ADHESION CARTE 2026']));
		$this->assertEquals(['Boulangerie Martin', 'card', '', ['RIOM', 'Carte 1234']], $this->split(NULL, NULL, ['PAIEMENT CB 2610 RIOM', 'BOULANGERIE MARTIN CARTE    1234']));

	}

	/** Seul un IBAN français, clé, banque et guichet en chiffres, se retire sans sa clé ; une référence en FR reste. */
	public function testFrenchReference(): void {

		$this->assertEquals(['Anatole Martin', 'transfer', '', ['FR2026ABCDEFGHI']], $this->split(NULL, NULL, ['VIR SEPA ANATOLE MARTIN', 'FR2026ABCDEFGHI']));
		$this->assertEquals(['Anatole Martin', 'transfer', '', []], $this->split(NULL, NULL, ['VIR SEPA ANATOLE MARTIN', 'FR0430001007344304Q050002']));

	}

	/** Les articles du nom de la structure ne comptent pas : « La Ferme » commence d'autres noms. */
	public function testStructureNameArticles(): void {

		$this->assertEquals(['Anatole Martin', 'transfer', 'Panier La Ferme des Collines', []], $this->split(NULL, NULL, ['VIR SEPA ANATOLE MARTIN', 'Panier La Ferme des Collines'], NULL, 'La Ferme du Bois'));
		$this->assertEquals(['Anatole Martin', 'transfer', 'Panier', []], $this->split(NULL, NULL, ['VIR SEPA ANATOLE MARTIN', 'Panier La Ferme du Bois'], NULL, 'La Ferme du Bois'));
		$this->assertEquals(['Anatole Martin', 'transfer', 'Panier', []], $this->split(NULL, NULL, ['VIR SEPA ANATOLE MARTIN', 'Panier JARDINS DE T'], NULL, 'Les Jardins de Tallende'));
		$this->assertEquals(['Anatole Martin', 'transfer', 'Panier T', []], $this->split(NULL, NULL, ['VIR SEPA ANATOLE MARTIN', 'Panier T'], NULL, 'Les Jardins de Tallende'));

	}

	/** La raison sociale se retire comme le nom d'usage. */
	public function testLegalName(): void {

		$this->assertEquals(['Anatole Martin', 'transfer', 'Panier', []], MemoLib::split(new Cashflow([
			'memo' => NULL,
			'name' => NULL,
			'remittance' => ['VIR SEPA ANATOLE MARTIN', 'Panier EARL DUPONT FRERES'],
			'transactionCode' => NULL,
		]), ['Les Jardins de Anatole', 'EARL Dupont Freres']));

	}

}
?>
