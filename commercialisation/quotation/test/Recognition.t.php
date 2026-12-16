<?php
namespace quotation;

/**
 * La reconnaissance d'un produit : ce qui décide de la cotation à laquelle son
 * prix ira (`QuotationLib`).
 *
 * C'est l'endroit du package où une erreur ne lève rien et ne se voit pas : un
 * produit rattaché de travers alimente une médiane qui n'est pas la sienne, et
 * personne ne peut le déduire de l'écran. Les garde-fous testés ici ont chacun
 * été posés après une mesure, et ce sont ces mesures que les cas rappellent.
 *
 * Trois familles : la **découpe des noms**, les **règles de mots** qui bornent la
 * reconnaissance par mots contenus, et la **famille d'unité** qui tranche entre
 * deux cotations candidates.
 *
 * Test purement unitaire : aucune base. Le chemin complet, qui a besoin du
 * référentiel en base, est éprouvé par `configure/review`, qui compare ses
 * propositions aux rattachements réels.
 *
 * Lancement : dev/test package=quotation file=Recognition
 */
class RecognitionTest extends \Test {

	/**
	 * La découpe d'un nom : minuscules, sans accent, sans ponctuation, sans les
	 * lettres isolées, et dédoublonnée.
	 *
	 * Elle passe par `toFqn()` et donc par ICU, et non par une table de caractères
	 * écrite à la main : celle-ci coupait « Jalapeño » en « jalape ».
	 */
	public function testWordsAreNormalised(): void {

		$this->assertEquals(['courge', 'potimarron', 'kg'], QuotationLib::getWords('Courge Potimarron (kg)'));
		$this->assertEquals(['jalapeno'], QuotationLib::getWords('Jalapeño'));
		$this->assertEquals(['echalote', 'de', 'semis'], QuotationLib::getWords('Échalote de semis'), '« de » fait deux lettres et reste');
		$this->assertEquals(['haricot', 'rame'], QuotationLib::getWords('Haricot à rame'), '« à » n\'en fait qu\'une et part');

	}

	/**
	 * Un mot répété ne compte qu'une fois : « Tomate tomate cerise » et « Tomate
	 * cerise » désignent la même chose, et les distinguer créerait deux graphies
	 * pour un seul produit.
	 */
	public function testWordsAreDeduplicated(): void {

		$this->assertEquals(['tomate', 'cerise'], QuotationLib::getWords('Tomate tomate cerise'));

	}

	/**
	 * La normalisation est **stable** : deux graphies qui ne diffèrent que par la
	 * casse, les accents ou la ponctuation tombent sur la même clé d'index.
	 */
	public function testNormalisationIsStableAcrossWritings(): void {

		$reference = QuotationLib::normalize('Courgette verte');

		$this->assertEquals($reference, QuotationLib::normalize('COURGETTE VERTE'));
		$this->assertEquals($reference, QuotationLib::normalize('courgette  verte'));
		$this->assertEquals($reference, QuotationLib::normalize('Courgette-verte'));

		// Le pluriel, lui, reste un autre mot : un lemmatiseur rapprocherait
		// « courgette » et « courge », qui sont deux cotations. Mesuré : la mise au
		// singulier des deux côtés rend un solde négatif de 18 produits.
		$this->assertDiffer($reference, QuotationLib::normalize('Courgettes vertes'));

	}

	/**
	 * Les mots de rejet interdisent tout rattachement, quelle que soit la cotation.
	 * Ils sont vérifiés au tout début de `recognize()` et pas seulement dans la
	 * reconnaissance par mots : le repli par espèce ne regarde pas le nom du
	 * produit, et « Aubergine déclassée » rejoignait la cotation Aubergine par là.
	 */
	public function testRejectWordsAreNormalisedForms(): void {

		foreach(QuotationLib::REJECT_WORDS as $word) {
			$this->assertEquals([$word], QuotationLib::getWords($word), $word.' est déjà sous sa forme normalisée');
		}

		// Les formes qu'un producteur écrit réellement tombent bien dessus.
		foreach(['Aubergine déclassée', 'COURGE DÉCLASSÉE', 'betterave abîmée'] as $name) {
			$this->assertTrue(
				array_intersect(QuotationLib::getWords($name), QuotationLib::REJECT_WORDS) !== [],
				'« '.$name.' » est reconnu comme second choix'
			);
		}

	}

	/**
	 * Les mots anodins sont ceux qu'une graphie **nue** a le droit de laisser
	 * derrière elle. Ils disent le conditionnement, le calibre ou l'origine, jamais
	 * le type : un mot de type dans cette liste ferait entrer « Oignon doux des
	 * Cévennes » sur la cotation de l'oignon jaune.
	 */
	public function testHarmlessWordsCarryNoType(): void {

		foreach(QuotationLib::HARMLESS_WORDS as $word) {
			$this->assertEquals([$word], QuotationLib::getWords($word), $word.' est déjà sous sa forme normalisée');
		}

		// Aucun mot de type connu ne s'y est glissé. La liste est courte à dessein :
		// tout ce qui n'y est pas produit une abstention, jamais un rattachement de
		// travers.
		// La liste des types est celle des mots qui distinguent une cotation d'une
		// autre dans le référentiel. Six d'entre eux avaient été mis dans les mots
		// anodins par inadvertance, et chacun aurait fait entrer un produit sur la
		// cotation voisine : « Ail frais » vendu au kilo serait parti sur l'ail sec.
		$types = [
			'cerise', 'ancienne', 'ronde', 'coulis', 'jaune', 'rouge', 'blanc', 'blanche', 'doux',
			'nouveau', 'nouvelle', 'frais', 'fraiche', 'botte', 'cuite', 'sec', 'seche', 'petits',
			'kilo', 'verte', 'vert', 'musquee', 'potimarron', 'butternut', 'spaghetti', 'primeur',
			'ferme', 'tendre', 'fane', 'rave', 'plat', 'mange', 'couleur', 'diversification',
		];

		foreach($types as $type) {
			$this->assertFalse(in_array($type, QuotationLib::HARMLESS_WORDS, TRUE), '« '.$type.' » distingue une cotation, il ne peut pas être anodin');
		}

	}

	/**
	 * Les deux listes ne se recoupent pas : un mot ne peut pas être à la fois
	 * anodin et rédhibitoire.
	 */
	public function testRejectAndHarmlessDoNotOverlap(): void {

		$this->assertEquals([], array_intersect(QuotationLib::REJECT_WORDS, QuotationLib::HARMLESS_WORDS));

	}

	/**
	 * Un produit vendu en plant se reconnaît à son nom **ou** à son unité, et les
	 * deux portées ne se mélangent jamais : une douzaine d'espèces se vendent à la
	 * fois en légume et en plant, et « Tomate » tout court désigne les deux.
	 */
	public function testNurseryIsDetectedByNameOrUnit(): void {

		$this->assertTrue(QuotationLib::isNursery('Plant de tomate', 'pièce'));
		$this->assertTrue(QuotationLib::isNursery('Tomate', 'godet'), 'l\'unité suffit');
		$this->assertTrue(QuotationLib::isNursery('Basilic en pot', 'pièce'));

		$this->assertFalse(QuotationLib::isNursery('Tomate cerise', 'kg'));
		$this->assertFalse(QuotationLib::isNursery('Courgette', 'pièce'));

	}

	/**
	 * Les marqueurs de pépinière du nom et ceux de l'unité sont deux listes
	 * distinctes, et elles doivent le rester : « plaque » est une unité de semis
	 * mais ne dit rien dans un nom de produit, « semis » l'inverse.
	 *
	 * Ajouter un marqueur ici sans l'ajouter dans le référentiel produit un alias
	 * mort : c'est la règle 4 du fichier de map.
	 */
	public function testNurseryVocabulariesAreNormalised(): void {

		foreach(QuotationLib::NURSERY_WORDS as $word) {
			$this->assertEquals([$word], QuotationLib::getWords($word), $word.' est sous sa forme normalisée');
		}

		foreach(QuotationLib::NURSERY_UNITS as $unit) {
			$this->assertEquals([$unit], QuotationLib::getWords($unit), $unit.' est sous sa forme normalisée');
		}

	}

	/**
	 * L'unité d'un produit peut avoir été créée par la structure : elle n'a alors
	 * pas de `fqn` et n'est reconnaissable qu'à son libellé.
	 *
	 * `plant` en est le seul cas admis aujourd'hui, et il porte 558 produits.
	 */
	public function testCustomUnitsAreRecognisedByLabel(): void {

		$standard = new \product\Unit(['fqn' => 'kg', 'singular' => 'kg']);
		$this->assertEquals('kg', SuggestionLib::getUnitFqn($standard));

		$custom = new \product\Unit(['fqn' => NULL, 'singular' => 'plant']);
		$this->assertEquals('one', SuggestionLib::getUnitFqn($custom), 'un plant se vend à la pièce');

		$inconnue = new \product\Unit(['fqn' => NULL, 'singular' => 'Godet 9cm']);
		$this->assertEquals(NULL, SuggestionLib::getUnitFqn($inconnue), 'ce qui n\'est pas dans la table reste inconnu');

		$this->assertEquals(NULL, SuggestionLib::getUnitFqn(new \product\Unit()), 'une unité absente ne vaut rien');

	}

	/**
	 * La reconnaissance au libellé ne tient pas compte de la casse ni des espaces
	 * de bord, et pas davantage : une correspondance approchée rattacherait
	 * « plateau x 4kg » à « plateau ».
	 */
	public function testLabelMatchingIsExactOnceTrimmed(): void {

		$this->assertEquals('one', SuggestionLib::getUnitFqn(new \product\Unit(['fqn' => NULL, 'singular' => ' Plant '])));
		$this->assertEquals(NULL, SuggestionLib::getUnitFqn(new \product\Unit(['fqn' => NULL, 'singular' => 'plant de tomate'])));

	}

	/**
	 * Le `fqn` prime toujours sur le libellé : une structure peut renommer une
	 * unité standard, ça ne change pas ce qu'elle est.
	 */
	public function testFqnWinsOverLabel(): void {

		$renommee = new \product\Unit(['fqn' => 'bunch', 'singular' => 'plant']);

		$this->assertEquals('bunch', SuggestionLib::getUnitFqn($renommee), 'le fqn fait foi');

	}

}
?>
