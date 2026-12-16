<?php
namespace help;

/**
 * Le masquage de ce qui part chez un modèle (`MaskLib`, décidé le 2026-11-14) : tout IBAN, et le nom,
 * l'adresse, les contacts, le SIREN, les comptes et les personnes de la structure, remplacés par des
 * marqueurs que `unmask()` rend à leur valeur dans la réponse.
 *
 * Les valeurs de la structure sont posées à la main, sous la forme que `getValues()` leur donne : leur
 * lecture en base s'éprouve avec la lecture des justificatifs, dans ses cas fermés. Les
 * IBAN sont fictifs, à clé juste. Aucune base, aucun appel.
 *
 * Lancement : dev/test package=help file=Mask
 */
class MaskTest extends \Test {

	const IBAN_FR = 'FR76 3000 6000 0112 3456 7890 189';
	const IBAN_DE = 'DE89370400440532013000';

	private function getValues(): array {

		return [
			MaskLib::STRUCTURE => ['GAEC du Moulin Vert'],
			MaskLib::ADDRESS => ['12 rue des Lilas', '26400 Crest'],
			MaskLib::PERSON => ['Bérénice Fauchard', 'Fauchard Bérénice', 'Fauchard'],
			MaskLib::PHONE => ['04 65 71 00 00'],
			MaskLib::SIREN => ['00000001800015', '000000018'],
			MaskLib::ACCOUNT => ['FR1320041010050500013M02606', '20041010050500013M02606', '0500013M026'],
		];

	}

	private function mask(string $text, array &$markers = []): string {
		return MaskLib::mask($text, $this->getValues(), $markers);
	}

	/** Un IBAN à clé juste se masque, quel qu'en soit le titulaire, et ce qui le suit reste. */
	public function testAnIbanIsMasked(): void {

		$markers = [];

		$this->assertEquals('Payable sur [IBAN_1].', $this->mask('Payable sur '.self::IBAN_FR.'.', $markers), 'un IBAN français en blocs');
		$this->assertEquals(['[IBAN_1]' => self::IBAN_FR], $markers, 'le marqueur garde la valeur d\'origine');

		$this->assertEquals('[IBAN_1] Réf 12', $this->mask(self::IBAN_DE.' Réf 12'), 'un IBAN allemand collé, sa référence garde');
		$this->assertEquals('Compte [IBAN_1] fin', $this->mask('Compte FR76 3000 6000 0112'."\n".'3456 7890 189 fin'), 'un IBAN coupé en fin de ligne');
		$this->assertEquals('BE : [IBAN_1]', $this->mask('BE : BE68 5390 0754 7034'), 'un pays de l\'espace SEPA');
		$this->assertEquals('IBAN : [IBAN_1] BIC', $this->mask('IBAN : FR90 3000 6000 01AB DE12 3456 789 BIC'), 'un bloc qui a la forme d\'un début d\'IBAN ne se relit pas dans l\'IBAN masqué');

	}

	/** Les formes qu'un document ou l'OCR donnent à un IBAN. */
	public function testAnIbanIsMaskedInAnyForm(): void {

		$this->assertEquals('Payable sur [IBAN_1].', $this->mask('Payable sur '.strtolower(self::IBAN_FR).'.'), 'en minuscules');
		$this->assertEquals('IBAN[IBAN_1] BIC', $this->mask('IBAN'.str_replace(' ', '', self::IBAN_FR).' BIC'), 'collé au mot qui l\'annonce');
		$this->assertEquals('| IBAN | [IBAN_1] |', $this->mask('| IBAN | '.str_replace(' ', ' | ', self::IBAN_FR).' |'), 'en cellules d\'un tableau rendu par l\'OCR');
		$this->assertEquals('Compte [IBAN_1]', $this->mask('Compte '.str_replace(' ', '/', self::IBAN_FR)), 'séparé par des barres obliques');
		$this->assertEquals('Compte [IBAN_1]', $this->mask('Compte '.str_replace(' ', '   ', self::IBAN_FR)), 'séparé par trois blancs');
		$this->assertEquals('Albanie [IBAN_1] fin', $this->mask('Albanie AL47212110090000000235698741 fin'), 'un pays hors de l\'espace SEPA, à sa clé');
		$this->assertEquals('Maroc [IBAN_1]', $this->mask('Maroc MA64011519000001205000534921'), 'un autre');
		$this->assertEquals('Réf MA64011519000001205000534922', $this->mask('Réf MA64011519000001205000534922'), 'hors de l\'espace SEPA, clé fausse et non annoncée');
		$this->assertEquals('Livraison de 12 bottes de carottes et 30 bottes de radis', $this->mask('Livraison de 12 bottes de carottes et 30 bottes de radis'), 'une phrase en minuscules');
		$this->assertEquals('TOTAL HT 20 100 00 EUR DONT TVA 5 50 SUR 100 00 EUR NET', $this->mask('TOTAL HT 20 100 00 EUR DONT TVA 5 50 SUR 100 00 EUR NET'), 'une ligne en capitales');

	}

	/**
	 * Une suite de la longueur de l'IBAN de son pays se masque, même à clé fausse ; plus courte, elle reste,
	 * sauf quand « IBAN », « RIB » ou « BIC » l'annonce.
	 */
	public function testOnlyAnIbanIsMasked(): void {

		$this->assertEquals('Réf [IBAN_1]', $this->mask('Réf FR7630006000011234567890188'), 'à la longueur de son pays, clé fausse et non annoncée');
		$this->assertEquals('Coordonnées [IBAN_1]', $this->mask('Coordonnées FR76 3000 6000 0112 3456 7890 188'), 'en blocs de quatre, clé fausse et non annoncée');
		$this->assertEquals('TVA FR12 345678901 Date 01/10/2026 Facture F2026', $this->mask('TVA FR12 345678901 Date 01/10/2026 Facture F2026'), 'une TVA, une date et un numéro qui font la longueur d\'un IBAN');
		$this->assertEquals('TVA FR90000000026', $this->mask('TVA FR90000000026'), 'un numéro de TVA d\'un fournisseur');
		$this->assertEquals('IBAN : [IBAN_1]', $this->mask('IBAN : FR76 3000 6000 0112 3456 7890 188'), 'annoncé, la clé mal lue par l\'OCR');
		$this->assertEquals('TVA FR90000000026 [IBAN_1]', $this->mask('TVA FR90000000026 '.self::IBAN_DE), 'un IBAN qui suit un numéro de TVA');

	}

	/** Le RIB en quatre blocs et le numéro de compte de la structure, seul, se masquent. */
	public function testAnAccountIsMasked(): void {

		$this->assertEquals('RIB [COMPTE_1]', $this->mask('RIB 30006 00001 12345678901 89'), 'un RIB français, de n\'importe qui');
		$this->assertEquals('Banque 20041 Guichet 01005 Compte [COMPTE_1] Clé 06', $this->mask('Banque 20041 Guichet 01005 Compte 0500013M026 Clé 06'), 'le numéro de compte de la structure, en colonnes');
		$this->assertEquals('| [COMPTE_1] |', $this->mask('| 30006 | 00001 | 12345678901 | 89 |'), 'un RIB en cellules d\'un tableau');
		$this->assertEquals("RIB [COMPTE_1]", $this->mask("RIB 30006\t00001\t12345678901\t89"), 'un RIB en colonnes tabulées');
		$this->assertEquals('Compte 3000600001[COMPTE_1]06', $this->mask('Compte 30006000010500013M02606'), 'le numéro de compte de la structure, collé au guichet et à la clé');
		$this->assertEquals('Réf 12345678', $this->mask('Réf 12345678'), 'une suite courte reste');

	}

	/** Le nom, l'adresse et les personnes se reconnaissent sans casse, sans accents, à une lettre près sur les mots longs. */
	public function testNamesAreMasked(): void {

		$this->assertEquals('Client : [STRUCTURE_1]', $this->mask('Client : GAEC DU MOULIN VERT'), 'en capitales');
		$this->assertEquals('Client : [STRUCTURE_1]', $this->mask('Client : Gaec du Moulin-Vert'), 'un tiret pour une espace');
		$this->assertEquals('Client : [STRUCTURE_1]', $this->mask('Client : GAEC DU MOULIM VERT'), 'une faute d\'OCR sur un mot long');
		$this->assertEquals('[ADRESSE_1], [ADRESSE_2]', $this->mask('12 Rue des Lilas, 26400 CREST'), 'l\'adresse');
		$this->assertEquals('Livré à [PERSONNE_1]', $this->mask('Livré à BERENICE FAUCHARD'), 'une personne, sans accent');
		$this->assertEquals('Livré à Mme [PERSONNE_1]', $this->mask('Livré à Mme Fauchard'), 'son nom seul');
		$this->assertEquals('voir www.[STRUCTURE_1].fr', $this->mask('voir www.gaecdumoulinvert.fr'), 'la forme collée dans une adresse web');

	}

	/** Un mot isolé d'un nom de plusieurs mots ne se masque pas : un fournisseur peut le porter. */
	public function testAWordOfANameIsNotMasked(): void {

		$this->assertEquals('Boulangerie du Moulin, Crest', $this->mask('Boulangerie du Moulin, Crest'));
		$this->assertEquals('Vert', $this->mask('Vert'));

	}

	/** Le SIREN de la structure, aussi au bout de son numéro de TVA ; un autre SIREN reste. */
	public function testIdentifiersAreMasked(): void {

		$markers = [];

		$this->assertEquals('SIRET [SIREN_1]', $this->mask('SIRET 000 000 018 00015', $markers), 'le SIRET avant le SIREN');
		$this->assertEquals(['[SIREN_1]' => '000 000 018 00015'], $markers, 'son marqueur se garde, pour être rendu');
		$this->assertEquals('TVA FR12[SIREN_1]', $this->mask('TVA FR12000000018'), 'le SIREN dans le numéro de TVA');
		$this->assertEquals('TVA FRX2[SIREN_1]', $this->mask('TVA FRX2000000018'), 'une clé de TVA à lettre');
		$this->assertEquals('SIRET [SIREN_1]00016', $this->mask('SIRET 00000001800016'), 'le SIREN d\'un autre établissement, collé à son NIC');
		$this->assertEquals('SIREN [SIREN_1]B', $this->mask('SIREN 000000018B'), 'une lettre lue par l\'OCR à sa suite');
		$this->assertEquals('SIREN 987654321', $this->mask('SIREN 987654321'), 'le SIREN d\'un fournisseur');

	}

	/** Toute adresse électronique et tout numéro de téléphone, de la structure ou d'un autre, par leur forme. */
	public function testContactsAreMasked(): void {

		$markers = [];

		$this->assertEquals('Mail [EMAIL_1] ou [EMAIL_2].', $this->mask('Mail contact@gaecdumoulinvert.example ou Jean.Dupont+factures@exemple.fr.', $markers), 'deux adresses, la fin de phrase reste');
		$this->assertEquals(['[EMAIL_1]' => 'contact@gaecdumoulinvert.example', '[EMAIL_2]' => 'Jean.Dupont+factures@exemple.fr'], $markers, 'chaque adresse se rend telle quelle');

		$this->assertEquals('Tél. [TELEPHONE_1]', $this->mask('Tél. 06 39 98 56 78'), 'à la française, en paires');
		$this->assertEquals('Tél. [TELEPHONE_1]', $this->mask('Tél. 06.39.98.56.78'), 'séparé par des points');
		$this->assertEquals('Tél. [TELEPHONE_1]', $this->mask('Tél. 0639985678'), 'collé, annoncé');
		$this->assertEquals('Portable : [TELEPHONE_1]', $this->mask('Portable : 06-39-98-56-78'), 'séparé par des tirets');
		$this->assertEquals('Tél. [TELEPHONE_1]', $this->mask('Tél. +33 (0)6 12 34 56 78'), 'à l\'internationale');
		$this->assertEquals('Tél. [TELEPHONE_1]', $this->mask('Tél. +33639985678'), 'à l\'internationale, collé');
		$this->assertEquals('Tél. [TELEPHONE_1]', $this->mask('Tél. 0033 6 12 34 56 78'), 'par 0033');
		$this->assertEquals('Tel [TELEPHONE_1]', $this->mask('Tel +32 2 123 45 67'), 'un autre indicatif');
		$this->assertEquals('Standard [TELEPHONE_1]', $this->mask('Standard 0465710000'), 'celui de la structure, collé sans annonce');
		$this->assertEquals('Tél. [TELEPHONE_1]', $this->mask('Tél. 0639.98.56.78'), 'séparateurs mêlés, annoncé');
		$this->assertEquals('Port. [TELEPHONE_1]', $this->mask('Port. 06/39/98/56/78'), 'barres obliques, annoncé');
		$this->assertEquals('Transport 0639.98.56.78', $this->mask('Transport 0639.98.56.78'), 'séparateurs mêlés, sans annonce');
		$this->assertEquals('€€€€€€ Tél. [TELEPHONE_1]', $this->mask('€€€€€€ Tél. 0639985678'), 'l\'annonce lue à travers un caractère coupé');
		$markersForeign = [];
		$this->assertEquals('Standard [TELEPHONE_1]', MaskLib::mask('Standard 262 262 12 34 56', [MaskLib::PHONE => ['+262 262 12 34 56']] + array_fill_keys([MaskLib::STRUCTURE, MaskLib::ADDRESS, MaskLib::PERSON, MaskLib::SIREN, MaskLib::ACCOUNT], []), $markersForeign), 'celui d\'une structure enregistrée à l\'étranger');
		$markersForeign = [];
		$this->assertEquals('Tél. [TELEPHONE_1]', MaskLib::mask('Tél. 0041 22 123 45 67', [MaskLib::PHONE => ['+41 22 123 45 67']] + array_fill_keys([MaskLib::STRUCTURE, MaskLib::ADDRESS, MaskLib::PERSON, MaskLib::SIREN, MaskLib::ACCOUNT], []), $markersForeign), 'celui d\'une structure enregistrée à l\'étranger, par 00');
		$this->assertEquals('Hôtel 0639985678', $this->mask('Hôtel 0639985678'), 'un mot qui finit par une annonce n\'annonce rien');
		$this->assertEquals('Transport. 0639985678', $this->mask('Transport. 0639985678'), 'ni un mot qui finit par « port. »');

	}

	/** Ce qui a la forme d'un nombre de dix chiffres ou de paires reste. */
	public function testOnlyAPhoneIsMasked(): void {

		foreach([
			'SIRET 987 654 321 00012' => 'un SIRET en blocs',
			'SIRET 98765432100012' => 'un SIRET collé',
			'TVA FR40987654321' => 'un numéro de TVA',
			'Facture n° 0639985678' => 'un numéro de facture de dix chiffres, non annoncé',
			'Facture F-06 12 34 56' => 'un numéro de facture en paires, trop court',
			'Total 1 234,56 EUR' => 'un montant',
			'Total 06 12 34 56,78 EUR' => 'un montant qui a la forme de paires',
			'Le 01.02.2026' => 'une date pointée',
			'Le 01/02/2026' => 'une date',
			'Échéance 06 12 2026' => 'une date en blocs',
			'+12,50 EUR' => 'un montant signé',
			'Réf +1 234,56' => 'un montant signé en blocs',
			'Total 06 39 98 56 78,90 EUR' => 'un montant de cinq paires, à décimales',
			'Compte 106 12 34 56 78' => 'une suite de paires qui ne commence pas par 0',
			'Écart +1 234 EUR' => 'un écart signé, trop court pour un indicatif',
			'Commande 01-99 00 67 89' => 'un numéro aux séparateurs mêlés',
		] as $text => $message) {
			$this->assertEquals($text, $this->mask($text), $message);
		}

	}

	/** Une même valeur garde son marqueur d'un texte à l'autre d'un appel, et chaque valeur a le sien. */
	public function testMarkersAreShared(): void {

		$markers = [];

		$this->assertEquals('[STRUCTURE_1]', $this->mask('GAEC du Moulin Vert', $markers));
		$this->assertEquals('[STRUCTURE_1] et [STRUCTURE_2]', $this->mask('GAEC du Moulin Vert et GAEC DU MOULIN VERT', $markers), 'une autre écriture, un autre marqueur, pour la rendre telle quelle');
		$this->assertEquals(['[STRUCTURE_1]' => 'GAEC du Moulin Vert', '[STRUCTURE_2]' => 'GAEC DU MOULIN VERT'], $markers);

	}

	/** Ce que le masquage remplace revient tel quel, chaque écriture sous son propre marqueur. */
	public function testMaskThenUnmask(): void {

		$text = 'GAEC du Moulin Vert, SIRET 000 000 018 00015, TVA FR12000000018. Tél. 04 65 71 00 00 ou 04.65.71.00.00, contact@gaecdumoulinvert.example. RIB 20041 01005 0500013M026 06, IBAN '.self::IBAN_FR.'. Total 120,00 EUR.';

		$markers = [];
		$masked = $this->mask($text, $markers);

		$this->assertEquals($text, MaskLib::unmask($masked, $markers), 'le texte rendu');
		$this->assertEquals(count($markers), count(array_unique($markers)), 'une valeur par marqueur');
		$this->assertEquals(2, count(array_filter(array_keys($markers), fn(string $marker) => str_starts_with($marker, '[TELEPHONE_'))), 'deux écritures du téléphone, deux marqueurs');
		$this->assertTrue(str_contains($masked, 'Total 120,00 EUR.'), 'le montant reste');

		foreach(['Moulin', '782', '0500013M026', '04 75', 'contact@', '3000'] as $value) {
			$this->assertFalse(str_contains($masked, $value), $value.' ne part pas');
		}

	}

	/** La réponse revient avec ses valeurs ; un marqueur inventé rend la chaîne nulle, le reste demeure. */
	public function testUnmask(): void {

		$markers = ['[STRUCTURE_1]' => 'GAEC du Moulin Vert', '[IBAN_1]' => self::IBAN_FR];

		$this->assertEquals([
			'acheteur' => ['nom' => 'GAEC du Moulin Vert', 'siren' => NULL],
			'iban' => self::IBAN_FR,
			'total' => 12.5,
			'lignes' => ['Livré à GAEC du Moulin Vert'],
		], MaskLib::unmask([
			'acheteur' => ['nom' => '[STRUCTURE_1]', 'siren' => NULL],
			'iban' => '[iban_1]',
			'total' => 12.5,
			'lignes' => ['Livré à [STRUCTURE_1]'],
		], $markers), 'en profondeur, minuscules comprises');

		$this->assertEquals(['nom' => NULL, 'ville' => 'Crest'], MaskLib::unmask(['nom' => '[PERSONNE_3]', 'ville' => 'Crest'], $markers), 'un marqueur que l\'appel n\'a pas posé');

	}

	/** Sans structure, seules les formes se masquent, et la consigne ne parle des marqueurs que s'il y en a. */
	public function testLanguageModelMask(): void {

		[$instruction, $content, $markers] = LanguageModelLib::mask(new \structure\Structure(), 'Relève.', 'GAEC du Moulin Vert, '.self::IBAN_FR);

		$this->assertEquals('Relève.'."\n\n".MaskLib::INSTRUCTION, $instruction);
		$this->assertEquals('GAEC du Moulin Vert, [IBAN_1]', $content);
		$this->assertEquals(['[IBAN_1]' => self::IBAN_FR], $markers);

		[$instruction, $content, $markers] = LanguageModelLib::mask(new \structure\Structure(), 'Relève.', 'Carottes 12,50');

		$this->assertEquals(['Relève.', 'Carottes 12,50', []], [$instruction, $content, $markers], 'rien à masquer');

	}

}
?>
