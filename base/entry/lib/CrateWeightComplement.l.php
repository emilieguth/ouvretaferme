<?php
namespace entry;

/**
 * Le poids d'une caisse, dit après elle : « 3 caisses de 8 kg ». Il règle le poids de l'espèce en même temps
 * que la récolte s'écrit, comme le champ « kg / caisse » du panneau Consigner (`\planning\HarvestWeekLib::buildCrate()`).
 *
 * Il passe avant la quantité, qui prendrait le premier nombre de « caisses de 8 kg 3 », et après la durée, la
 * date et la saison, qui lisent « caisses de 8 h », « caisses de 12 octobre » ou « caisses de 2025 » avec le mot
 * qui suit le nombre. La durée laisse le poids en frappe de « 3 caisses de 8 » (`isWeight()`). Il ne prend pas le mot des
 * caisses, que l'unité lit ensuite. La liaison entre les deux est retirée avant les
 * compléments, et le moteur la donne par sa place (`$links`, `EntryLib::readText()`) : un « de » juste derrière
 * le mot des caisses ou derrière leur nombre distingue « caisses de 8 » et « caisses tomate 3 de 8 » de
 * « caisses 3 », où le nombre est la quantité, de « caisses tomate 3 », où la place vide est celle de l'objet,
 * et de « caisses du 12 », qui dit un jour.
 */
class CrateWeightComplementLib extends ComplementLib {

	/**
	 * Le premier mot qui manque au poids, que le grisé montre (`getHint()`) : la liaison, le poids, son unité.
	 */
	const string HINT_LINK = 'link';
	const string HINT_WEIGHT = 'weight';
	const string HINT_UNIT = 'unit';

	public static function getIntentions(): array {
		return ['harvest'];
	}

	public static function read(array &$words, mixed &$value, ?int $typing, string $intention, array $links = []): void {

		foreach($words as $positionWeight => $word) {

			if(
				self::isWeight($words, $links, $positionWeight) === FALSE or
				preg_match('/^([0-9]+)([.,]([0-9]*))?$/', $word, $match) === 0
			) {
				continue;
			}

			$decimalAwaited = (($match[2] ?? '') !== '' and ($match[3] ?? '') === '');

			// « 8, » fini n'est pas un poids.
			if($decimalAwaited and $positionWeight !== $typing) {
				return;
			}

			$crateWeight = round((float)($match[1].'.'.($match[3] ?? '0')), 2);
			unset($words[$positionWeight]);

			// En cours de frappe, « 8, » attend sa décimale et « 0 » est le début de 0,5 : ni l'un ni l'autre n'est
			// encore le poids, qu'une écriture prendrait tel quel ou que les bornes refuseraient
			// (`HarvestIntentionLib::resolve()`). Le mot est pris sans valeur, et la question reste posée.
			if($positionWeight === $typing and ($decimalAwaited or $crateWeight === 0.0)) {
				return;
			}

			$value = $crateWeight;

			$positionUnit = $positionWeight + 1;

			if(
				array_key_exists($positionUnit, $words) and
				UnitComplementLib::getUnits($words[$positionUnit], $positionUnit === $typing) === [\series\Task::KG]
			) {
				unset($words[$positionUnit]);
			}

			return;

		}

	}

	/**
	 * Si le mot à `$position` est à la place du poids, lié par « de » au mot des caisses qui le précède, ou au
	 * nombre de caisses quand le mot des caisses est plus haut dans la phrase : « 3 de 8 caisses » ne dit pas
	 * clairement trois caisses de 8 kg. La puce de l'unité pose ce mot
	 * devant le nombre tapé ensuite, et le jeton de la série remet l'espèce entre les deux : « caisses mâche 3 de 8 ».
	 */
	public static function isWeight(array $words, array $links, int $position): bool {

		if(
			array_key_exists($position, $words) === FALSE or
			in_array($links[$position - 1] ?? NULL, ['de', 'd\''], TRUE) === FALSE
		) {
			return FALSE;
		}

		if(self::isCrate($words, $position - 2)) {
			return TRUE;
		}

		return (
			self::isNumber($words, $position - 2) and
			array_filter(array_keys($words), fn(int $positionCrate) => ($positionCrate < $position - 2 and self::isCrate($words, $positionCrate))) !== []
		);

	}

	private static function isCrate(array $words, int $position): bool {
		return (array_key_exists($position, $words) and UnitComplementLib::getUnits($words[$position], FALSE) === [UnitComplementLib::CRATE]);
	}

	/**
	 * Un nombre positif, de la forme que lit la quantité (`QuantityComplementLib::read()`) : un nombre de caisses
	 * n'est jamais négatif.
	 */
	private static function isNumber(array $words, int $position): bool {
		return (array_key_exists($position, $words) and preg_match('/^[0-9]+([.,][0-9]*)?$/', $words[$position]) === 1);
	}

	/**
	 * Le premier mot qui manque au poids (`place`), tant que l'espèce n'en a pas et que le nombre de caisses est
	 * dit : la liaison derrière le mot des caisses ou derrière leur nombre (`isWeight()`), le poids derrière sa
	 * liaison. Le poids en frappe ne laisse que son unité, que la lecture sait taire. `space` dit si le grisé commence par une espace, la frappe
	 * n'en ayant pas encore posé derrière le dernier mot.
	 */
	public static function getHint(string $text, array $reading): ?array {

		if(
			$reading['refusal'] !== NULL or
			$reading['object']->empty() or
			$reading['complements']['unit'] !== UnitComplementLib::CRATE
		) {
			return NULL;
		}

		$words = EntryLib::split($text);
		$typing = EntryLib::getTyping($text, $words);

		$last = end($words);

		if($reading['complements']['crateWeight'] !== NULL) {
			return ($typing !== NULL and $reading['complementsNamed']['crateWeight'] === [$last]) ? ['place' => self::HINT_UNIT, 'space' => TRUE] : NULL;
		}

		if(
			$reading['object']['crateWeight'] !== NULL or
			$reading['complements']['quantity'] === NULL
		) {
			return NULL;
		}

		// Le nombre des caisses ne laisse la place du poids que s'il est la quantité lue : « 3 caisses 8 » commence
		// une durée. La lecture rend les mots de la quantité, pas leur place : un nombre que la phrase dit deux fois,
		// « 3 caisses 3 », ne se sait pas la quantité, et le grisé se tait plutôt que de mener à un refus.
		$positionLast = array_key_last($words);

		if(self::isCrate($words, $positionLast) or self::isQuantity($words, $positionLast, $reading)) {
			return ['place' => self::HINT_LINK, 'space' => ($typing !== NULL)];
		}

		if(
			$last === 'de' and (
				self::isCrate($words, $positionLast - 1) or
				self::isQuantity($words, $positionLast - 1, $reading)
			)
		) {
			return ['place' => self::HINT_WEIGHT, 'space' => ($typing !== NULL)];
		}

		return NULL;

	}

	private static function isQuantity(array $words, int $position, array $reading): bool {
		return (
			$reading['complementsNamed']['quantity'] === [$words[$position]] and
			count(array_keys($words, $words[$position], TRUE)) === 1
		);
	}

}
?>
