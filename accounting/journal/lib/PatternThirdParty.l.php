<?php
namespace journal;

class PatternThirdPartyLib extends PatternThirdPartyCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['pattern', 'thirdParty'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return [];
	}

	/**
	 * Les liens issus du champ multiple, dédoublonnés. Le champ pose autant de <input name="thirdParty[]">
	 * que d'items choisis. Un tiers qui n'existe pas, ou plus, se refuse au lieu de s'écarter : une trame
	 * enregistrée sans lui ne dirait pas qu'il manque, à l'écran comme sous une clé.
	 */
	public static function buildFromInput(Pattern $ePattern, array $input): \Collection {

		$cPatternThirdParty = new \Collection();
		$ids = array_map(intval(...), $input['thirdParty'] ?? []);

		if($ids === []) {
			return $cPatternThirdParty;
		}

		$cThirdParty = \thirdParty\ThirdPartyLib::getByIds($ids, index: 'id');
		$idsSeen = [];

		foreach($ids as $id) {

			if($cThirdParty->offsetExists($id) === FALSE) {
				Pattern::fail('thirdPartiesList.unknown');
				continue;
			}

			if(in_array($id, $idsSeen)) {
				continue;
			}

			$idsSeen[] = $id;

			$cPatternThirdParty[] = new PatternThirdParty([
				'pattern' => $ePattern,
				'thirdParty' => $cThirdParty[$id],
			]);

		}

		return $cPatternThirdParty;

	}

	/**
	 * Le tiers est hydraté ici : l'appelant affiche des noms, jamais des identifiants. Le tri par
	 * nom se fait sur la collection, la table ne porte que des identifiants.
	 */
	public static function delegateByPattern(): PatternThirdPartyModel {

		return PatternThirdParty::model()
			->select(['thirdParty' => \thirdParty\ThirdParty::getSelection()] + PatternThirdParty::getSelection())
			->delegateCollection('pattern', callback: fn(\Collection $cPatternThirdParty) => $cPatternThirdParty->sort(['thirdParty' => ['name' => SORT_ASC]]));

	}

	public static function getByPattern(Pattern $ePattern): \Collection {

		return PatternThirdParty::model()
			->select(PatternThirdParty::getSelection())
			->wherePattern($ePattern)
			->getCollection();

	}

	public static function getThirdPartiesByPattern(Pattern $ePattern): \Collection {

		return PatternThirdParty::model()
			->select(['thirdParty' => \thirdParty\ThirdParty::getSelection()])
			->wherePattern($ePattern)
			->getCollection()
			->getColumnCollection('thirdParty')
			->sort(['name' => SORT_ASC]);

	}

	/**
	 * La table n'a pas de clé technique : la suppression se fait par critère, pas par élément.
	 */
	public static function deleteByPattern(Pattern $ePattern): void {

		PatternThirdParty::model()
			->wherePattern($ePattern)
			->delete();

	}

	public static function deleteByThirdParties(Pattern $ePattern, array $idsThirdParty): void {

		if($idsThirdParty === []) {
			return;
		}

		PatternThirdParty::model()
			->wherePattern($ePattern)
			->whereThirdParty('IN', $idsThirdParty)
			->delete();

	}

}
?>
