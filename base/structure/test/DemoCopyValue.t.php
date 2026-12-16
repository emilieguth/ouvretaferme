<?php
namespace structure;

/**
 * Ce que la copie de la démonstration lit dans la source pour une propriété (`DemoLib::getCopyValue()`),
 * sans rien copier : une expression posée par une règle d'anonymisation remplace la colonne, une
 * propriété sans expression se copie, et une propriété écartée reçoit la règle qui vide
 * (`DemoLib::getCopyRules()`) même quand la sienne la garde.
 *
 * Les expressions sont posées par le test : celles que rend `\data\AnonymizeLib::getExpressions()`
 * portent un sel tiré à chaque rechargement, et ce qui s'éprouve ici est leur place dans la requête,
 * pas leur texte.
 *
 * Et les lignes qu'elle lit (`DemoLib::getCopyCondition()`) : une condition posée par les ventes
 * (`\selling\DemoLib::getCopyConditions()`) reste sous la borne de structure, même quand elle porte un OR.
 *
 * Lancement : dev/test package=structure file=DemoCopyValue
 */
class DemoCopyValueTest extends \Test {

	const EXPRESSION = 'IF(`email` IS NULL, NULL, "expression")';

	public function testExpressionReplacesProperty(): void {

		$m = new \user\UserModel();

		$value = DemoLib::getCopyValue($m, 'email', ['user\\User' => $m], ['user\\User' => ['email' => self::EXPRESSION]]);

		$this->assertTrue(str_starts_with($value, self::EXPRESSION.' AS '), "L'expression d'une règle d'anonymisation ne remplace pas la colonne dans la copie");

	}

	public function testPropertyWithoutExpressionIsCopied(): void {

		$m = new \user\UserModel();

		$value = DemoLib::getCopyValue($m, 'email', ['user\\User' => $m], ['user\\User' => ['phone' => self::EXPRESSION]]);

		$this->assertFalse(str_contains($value, ' AS '), "Une propriété sans expression ni écart ne part pas telle quelle");

	}

	public function testExcludedPropertyIsCleared(): void {

		$m = new \user\UserModel();

		$rulesCopy = DemoLib::getCopyRules($m, ['id' => [\data\AnonymizeSetting::KEEP, 'identifiant']], ['id' => 'montrée'], ['id']);

		$this->assertEquals(\data\AnonymizeSetting::CLEAR, $rulesCopy['id'][0] ?? NULL, "Une propriété écartée ne part pas vide quand sa règle la garde ou qu'elle est déclarée montrée");

	}

	/**
	 * MySQL évalue la condition des ventes sur une ligne écrite dans la requête, sans lire aucune table.
	 * AND liant avant OR, des conditions jointes sans parenthèses copieraient une vente d'exemple d'une
	 * autre structure par la branche `id IN (…)`, et un panier de la structure copiée par la branche
	 * `structure = …` : c'est ainsi qu'une ligne de panier partait dans la démonstration.
	 */
	public function testSaleConditionWithOrStaysBounded(): void {

		$condition = new \ReflectionMethod(DemoLib::class, 'getCopyCondition')->invoke(NULL, new \selling\SaleModel());

		$this->assertFalse($this->isCopied($condition, DemoLib::COPY_STRUCTURE + 1, \selling\SellingSetting::EXAMPLE_SALE_PRIVATE, \selling\Sale::PRO, \selling\Sale::CONFIRMED), "Une vente d'exemple d'une autre structure part dans la démonstration par une branche de l'OR (".$condition.")");
		$this->assertFalse($this->isCopied($condition, DemoLib::COPY_STRUCTURE, 1, \selling\Sale::PRIVATE, \selling\Sale::BASKET), "Un panier de la structure copiée part dans la démonstration (".$condition.")");
		$this->assertTrue($this->isCopied($condition, DemoLib::COPY_STRUCTURE, 1, \selling\Sale::PRIVATE, \selling\Sale::CONFIRMED), "Une vente confirmée à un particulier de la structure copiée ne part pas (".$condition.")");

	}

	private function isCopied(string $condition, int $structure, int $id, string $type, string $preparationStatus): bool {

		$pdo = Member::model()->pdo();

		$sql = 'SELECT COUNT(*) FROM (SELECT '.$structure.' AS structure, '.$id.' AS id, '.$pdo->quote($type).' AS type, '.$pdo->quote($preparationStatus).' AS preparationStatus) AS source WHERE '.$condition;

		return ((int)$pdo->query($sql)->fetchColumn() === 1);

	}

}
?>
