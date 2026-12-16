<?php
namespace selling;

/**
 * Le prix d'une ligne de l'étal suit les paliers de remise sur volume quand la quantité se tape au pavé, comme sous le +
 * d'une carte. Le pavé ouvert passe de sa ligne à sa feuille (`SellingStall.open()`), alors que la table des paliers et
 * le prix de base restent sur la ligne (`data-price-steps`, `data-unit-price`, `StallUi`) : l'écouteur délégué de
 * item.js, qui les cherche parmi les parents du champ, ne voyait plus rien, et une quantité tapée gardait le prix de
 * base. `SellingStall.recalculateSteps()` lit la ligne ouverte et passe ses champs à `Item.recalculateSteps()`, qui
 * garde ses règles : rien sur un prix unitaire verrouillé, rien sur un prix tapé hors du barème.
 *
 * Les vraies classes tournent dans node, extraites telles quelles de leurs fichiers (`MainKeypad`, `SellingKeypad`,
 * `SellingStall`, `Item`, `PriceInitial`), sur une ligne et un pavé factices qui ne portent que ce que le calcul lit.
 * Que l'écouteur de la feuille passe avant le calcul du montant (`Item.recalculateLock()`, en capture) s'éprouve dans
 * Chrome.
 *
 * Lancement : dev/test package=selling file=StallPriceSteps
 */
class StallPriceStepsTest extends \Test {

	public function testTypedInSheet(): void {

		// [champ touché, quantité, prix unitaire, prix verrouillé, paliers] => [prix unitaire, prix remisé, case du prix remisé en vue, libellé du bouton]
		$cases = [
			'3 kg tapés, palier franchi' => [['number', '3', '3.40', FALSE, TRUE], ['3.4', '2.9', TRUE, 'Remise sur volume']],
			'2 kg tapés, au palier' => [['number', '2', '3.40', FALSE, TRUE], ['3.4', '2.9', TRUE, 'Remise sur volume']],
			'1 kg tapé, sous le palier' => [['number', '1', '3.40', FALSE, TRUE], ['3.4', '', FALSE, 'Remise']],
			'prix unitaire verrouillé' => [['number', '3', '3.40', TRUE, TRUE], ['3.40', '', FALSE, 'Remise']],
			'prix unitaire tapé hors du barème' => [['number', '3', '3.10', FALSE, TRUE], ['3.10', '', FALSE, 'Remise']],
			'saisie du prix unitaire' => [['unitPrice', '3', '3.40', FALSE, TRUE], ['3.40', '', FALSE, 'Remise']],
			'produit sans paliers' => [['number', '3', '3.40', FALSE, FALSE], ['3.40', '', FALSE, 'Remise']],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => $case[0], $cases)));

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $label) {
			$this->assertEquals($cases[$label][1], $results[$position], $label);
		}

	}

	private function play(array $cases): ?array {

		$sources = '';

		$heads = [
			['main/main/static/js/keypad.js', "\nclass MainKeypad {"],
			['commercialisation/selling/static/js/keypad.js', "\nclass SellingKeypad extends MainKeypad {"],
			['commercialisation/selling/static/js/stall.js', "\nclass SellingStall extends SellingKeypad {"],
			['commercialisation/selling/static/js/item.js', "\nclass Item {"],
			['base/product/static/js/priceInitial.js', "\nclass PriceInitial {"],
		];

		foreach($heads as [$file, $head]) {

			$source = file_get_contents(LIME_DIRECTORY.'/'.$file);

			$start = strpos($source, $head);
			$end = ($start === FALSE) ? FALSE : strpos($source, "\n}\n", $start);

			if($this->assertTrue($start !== FALSE and $end !== FALSE, $file.' déclare '.trim($head, "\n {")) === FALSE) {
				return NULL;
			}

			$sources .= substr($source, $start, $end - $start + 2);

		}

		$script = '
			const nodes = {};
			const qs = selector => nodes[selector] ?? null;

			const classList = names => ({
				contains: name => names.includes(name),
				add: name => names.push(name),
				remove: name => names.splice(names.indexOf(name) >>> 0, 1)
			});

			'.$sources.'

			const play = ([touched, number, unitPrice, locked, steps]) => {

				const fields = {
					number: {name: "number[1]", value: number, dataset: {}},
					unitPrice: {name: "unitPrice[1]", value: unitPrice, dataset: {}},
					discount: {name: "unitPriceDiscount[1]", value: "", dataset: {}}
				};

				Object.values(fields).forEach(field => {
					field.matches = selector => (selector === "input[name^=\"number\"]" && field.name.startsWith("number"));
					field.firstParent = () => null;
				});

				const box = {hidden: true, hide: () => box.hidden = true, removeHide: () => box.hidden = false};

				const link = {
					innerHTML: "Remise",
					classList: classList(locked ? ["disabled"] : []),
					dataset: {
						priceDiscountReference: "r1",
						visible: "0",
						placeholder: "Prix remisé",
						labelFolded: "Remise",
						labelSteps: "Remise sur volume",
						labelDiscount: "Prix remisé"
					}
				};

				const one = {
					"[name=\"unitPrice\"], [name^=\"unitPrice[\"]": fields.unitPrice,
					"[name=\"unitPriceDiscount\"], [name^=\"unitPriceDiscount[\"]": fields.discount,
					"[data-price-discount=\"link\"]": link,
					"[data-price-discount=\"link\"][data-price-discount-reference=\"r1\"]": link,
					"[data-price-discount-reference=\"r1\"] input": fields.discount
				};

				const all = {
					"[data-price-discount=\"field\"][data-price-discount-reference=\"r1\"]": [box]
				};

				// Le pavé est dans la feuille, hors de la ligne qui porte les paliers
				const keypad = {
					qs: selector => one[selector] ?? null,
					qsa: (selector, callback) => (all[selector] ?? []).forEach(callback)
				};

				const row = {
					dataset: Object.assign({unitPrice: "3.4"}, steps ? {priceSteps: JSON.stringify([{from: 2, price: 2.9}])} : {}),
					classList: classList(["stall-row", "util-basket-row-open"]),
					qs: () => null
				};

				nodes["#stall-rows .util-basket-row-open"] = row;
				nodes["#stall-keypad-sheet"] = {qs: selector => (selector === ".util-keypad") ? keypad : null};

				SellingStall.recalculateSteps(fields[touched]);

				return [String(fields.unitPrice.value), String(fields.discount.value), box.hidden === false, link.innerHTML];

			};

			process.stdout.write(JSON.stringify('.json_encode($cases).'.map(play)));
		';

		$results = $this->evalNode($script);

		if($results === NULL or $this->assertTrue(count($results) === count($cases), 'node rend un résultat par cas') === FALSE) {
			return NULL;
		}

		return $results;

	}

}
?>
