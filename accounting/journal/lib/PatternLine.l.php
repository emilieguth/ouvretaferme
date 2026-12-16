<?php
namespace journal;

class PatternLineLib extends PatternLineCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['pattern', 'position', 'accountNumber', 'accountLabel', 'description', 'type', 'amountMode', 'amountValue', 'amountFixed', 'vatRate', 'vatCoefficient', 'vatRule'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['position', 'accountNumber', 'accountLabel', 'description', 'type', 'amountMode', 'amountValue', 'amountFixed', 'vatRate', 'vatCoefficient', 'vatRule'];
	}

	public static function buildFromInput(\journal\Pattern $ePattern, array $input, ?bool $hasVat = NULL): \Collection {

		$hasVat ??= \journal\PatternLib::hasVat();

		$ignored = ['position'];

		// Un champ absent du POST n'est pas un champ non construit : le framework le lit à NULL et
		// l'écrit sur l'élément existant. L'écran ne montrant pas la TVA sur une structure non
		// assujettie, la construire effacerait les taux que l'arbitrage veut conserver en base.
		if($hasVat === FALSE) {
			$ignored = array_merge($ignored, ['vatRate', 'vatCoefficient', 'vatRule']);
		}

		$properties = array_values(array_diff(self::getPropertiesUpdate(), $ignored));

		$cPatternLineExisting = \journal\PatternLib::getLines($ePattern);
		$cPatternLine = new \Collection();

		$position = 0;
		$idsSeen = [];

		foreach(($input['lineId'] ?? []) as $index => $lineId) {

			$id = (int)$lineId;

			if($id > 0 and in_array($id, $idsSeen)) {

				\journal\Pattern::fail('linesDuplicate', wrapper: 'patternLines');

				return new \Collection();

			}

			$ePatternLine = $cPatternLineExisting->offsetExists($id) ? $cPatternLineExisting[$id] : new PatternLine(['pattern' => $ePattern]);

			$accountBefore = $ePatternLine['accountNumber'] ?? NULL;

			$ePatternLine['position'] = $position;

			$l = new \PropertyList('update');
			$ePatternLine->buildIndex($properties, $input, $index, $l);

			// Une ligne neuve n'a aucune de ces clés puisqu'elles ne sont pas construites : les
			// contrôles qui les lisent ensuite (checkVatComplement, checkVatRate, checkPrivateShare)
			// lèveraient un warning, et en dev il part dans la réponse ajax. Une ligne existante,
			// elle, les porte déjà et n'est pas touchée.
			foreach(array_diff(self::getPropertiesUpdate(), $properties, ['position']) as $property) {

				if($ePatternLine->offsetExists($property) === FALSE) {
					$ePatternLine[$property] = NULL;
				}

			}

			// Le taux survit à l'écran qui ne le montre plus, mais pas au compte qu'il concernait :
			// conservé sur un compte qui n'accepte aucune TVA, il rendrait la trame fausse le jour où
			// la structure redevient assujettie, et les contrôles de cohérence ne tournent plus ici.
			if(
				$hasVat === FALSE
				and $accountBefore !== NULL
				and $ePatternLine['accountNumber'] !== $accountBefore
			) {

				foreach(['vatRate', 'vatCoefficient', 'vatRule'] as $property) {
					$ePatternLine[$property] = NULL;
				}

			}

			if($l->isBuilt($properties) === FALSE) {
				continue;
			}

			$idsSeen[] = $id;
			$cPatternLine[] = $ePatternLine;
			$position++;

		}

		return $cPatternLine;

	}

	public static function delegateByPattern(): PatternLineModel {

		return PatternLine::model()
			->select(PatternLine::getSelection())
			->sort(['position' => SORT_ASC])
			->delegateCollection('pattern');

	}

}
?>
