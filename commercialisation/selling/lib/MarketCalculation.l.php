<?php
namespace selling;

/**
 * Le banc du calcul de caisse (chantier caisse, lot L3a) : les ventes de caisse livrées, lues sous la forme que
 * l'appareil scelle, recalculées sous node par `static/js/marketCalculation.js`, le fichier même que l'écran
 * chargera, puis comparées à ce que le serveur a écrit.
 *
 * Huit appelants, et eux seuls : le banc `selling/configure/marketCalculation`, sur les ventes de la base, le
 * test `MarketCalculation`, sur celles qu'il fait écrire au serveur et sur les méthodes du module qu'il éprouve à
 * part (`evaluateByNode()`), et six tests qui chargent par `evaluateByNode()` un autre module de la caisse :
 * `MarketDeviceSeal` le sceau (`static/js/marketDeviceSeal.js`, lot L3c), pour le comparer à MarketDeviceLib,
 * `MarketDeviceQueue` les décisions de la file (`static/js/marketDeviceQueue.js`, lot L3c-file),
 * `MarketDeviceLogout` le garde de la déconnexion et `MarketDeviceEngine` le moteur de la caisse
 * (`static/js/marketDevice.js`), sur leurs doubles posés par `$setup`, `MarketDeviceDraft` la vente en cours
 * (`static/js/marketDeviceDraft.js`, lot L3c-vente) et `MarketDeviceScreen` les ventes que ses gestes
 * construisent, envoyées ensuite au serveur. Aucune route, aucun autre Lib.
 * La classe ne lit que la base commune, où vivent les ventes et leurs lignes, n'ouvre aucune base de structure et
 * n'écrit nulle part, ni en base ni sur le disque : node reçoit les ventes par son entrée standard et rend ses
 * calculs par sa sortie.
 */
class MarketCalculationLib {

	/** Les ventes lues par requête : une tranche tient en mémoire quelle que soit la taille de la base. */
	const BATCH = 1000;

	/** Les secondes que node peut passer sans rien lire ni rien rendre avant que le banc ne s'arrête. */
	const IDLE = 30;

	/**
	 * La mise en production du dernier changement de la règle (une remise ne porte jamais sur une ligne à prix unitaire
	 * négatif, décidé le 2026-11-19) : le banc juge le module sur les ventes en ligne créées depuis, que le serveur a
	 * écrites avec le calcul d'aujourd'hui.
	 */
	const SINCE = '2026-11-19 14:00:00';

	/** Le module que node charge, celui même que l'écran chargera, et la classe qu'il en lit. */
	const MODULE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketCalculation.js';
	const CLASS_NAME = 'SellingMarketCalculation';

	/**
	 * Les ventes de caisse livrées, par `id` croissant : `$saleIds` en borne la lecture à quelques-unes, et
	 * `$structureIdsExcluded` écarte des structures. Chaque vente rend son entrée pour le module, la forme scellée et ce
	 * que le serveur a écrit, en entiers comme le module les rend.
	 */
	public static function getSalesForBench(array $structureIdsExcluded = [], array $saleIds = []): \Generator {

		$saleIdAfter = 0;

		do {

			$cSale = Sale::model()
				->select(['id', 'marketDevice', 'createdAt', 'taxes', 'shipping', 'discountPercent', 'discountValue', 'discountPercentCalculated', 'priceInitial', 'vatByRate', 'vat', 'priceIncludingVat', 'priceExcludingVat'])
				->whereProfile(Sale::SALE_MARKET)
				->wherePreparationStatus(Sale::DELIVERED)
				->whereId('>', $saleIdAfter)
				->whereId('IN', $saleIds, if: $saleIds !== [])
				->whereStructure('NOT IN', $structureIdsExcluded, if: $structureIdsExcluded !== [])
				->sort(['id' => SORT_ASC])
				->getCollection(0, self::BATCH, index: 'id');

			if($cSale->empty()) {
				return;
			}

			$saleIdAfter = $cSale->last()['id'];

			// Les ingrédients d'une composition suivent leur ligne, que `SaleLib::recalculate()` est seul à compter
			$cItem = Item::model()
				->select(['sale', 'parent', 'locked', 'number', 'unitPrice', 'unitPriceInitial', 'price', 'packaging', 'vatRate', 'discountable'])
				->whereSale('IN', $cSale)
				->whereIngredientOf(NULL)
				->sort(['id' => SORT_ASC])
				->getCollection();

			// Une vente livrée peut n'avoir plus aucune ligne, et le serveur ne lui écrit alors aucun total
			$itemsBySale = array_fill_keys($cSale->getIds(), []);

			foreach($cItem as $eItem) {
				$itemsBySale[$eItem['sale']['id']][] = $eItem;
			}

			foreach($cSale as $eSale) {

				$items = $itemsBySale[$eSale['id']];

				yield [
					'id' => $eSale['id'],
					'device' => $eSale['marketDevice']->notEmpty(),
					'createdAt' => $eSale['createdAt'],
					'shipping' => ($eSale['shipping'] !== NULL),
					'empty' => ($items === []),
					'input' => self::getInput($eSale, $items),
					'written' => self::getWritten($eSale, $items),
				];

			}

		} while($cSale->count() === self::BATCH);

	}

	/**
	 * L'entrée du module pour une vente écrite : la remise écrite, déjà plafonnée et arrondie s'il le fallait, donc
	 * jamais l'arrondi à rejouer.
	 */
	public static function getInput(Sale $eSale, array $items): array {

		return [
			'taxes' => $eSale['taxes'],
			'discountPercent' => $eSale['discountPercent'],
			'discountValue' => (int)round($eSale['discountValue'] * 100),
			'round' => FALSE,
			'bounds' => MarketDeviceLib::getBounds(),
			'items' => array_map(fn(Item $eItem) => self::getInputItem($eItem, $eItem['vatRate'], $eItem['discountable']), $items),
		];

	}

	/**
	 * La remise d'une ligne vendue à partir d'un article du marché : celle de son produit, que `ItemLib::prepareCreate()`
	 * pose à l'écriture par-dessus celle que l'article lui a copiée, et la remise pour une ligne sans produit. Une ligne
	 * déjà écrite porte donc la bonne valeur, et seule une vente à venir a besoin de la lire ici.
	 */
	public static function getDiscountable(Item $eItemParent): bool {

		$eItemParent->expects(['product']);

		if($eItemParent['product']->empty()) {
			return TRUE;
		}

		$eItemParent['product']->expects(['discountable']);

		return $eItemParent['product']['discountable'];

	}

	/** Une ligne pour le module : sa forme scellée, avec le taux et la remise que l'article du marché lui donne. */
	public static function getInputItem(Item $eItem, float $vatRate, bool $discountable): array {

		return self::getContentItem($eItem) + [
			'vatRate' => $vatRate,
			'discountable' => $discountable,
		];

	}

	/**
	 * La forme scellée d'une ligne (`MarketDeviceLib::getContentItem()`). Une ligne vendue avant que la caisse ne
	 * reprenne les articles du marché n'a pas de parent, que cette forme porte sans s'en servir pour calculer.
	 */
	private static function getContentItem(Item $eItem): array {

		if($eItem['parent']->empty()) {
			$eItem = clone $eItem;
			$eItem['parent'] = new Item(['id' => NULL]);
		}

		return MarketDeviceLib::getContentItem($eItem);

	}

	/** Ce que le serveur a écrit d'une vente, sous les entiers que rend le module. */
	public static function getWritten(Sale $eSale, array $items): array {

		// Le serveur écrit NULL sur une vente vidée de ses lignes (SaleLib::recalculate()), que le banc ne compare pas
		$toCents = fn(?float $value): ?int => ($value === NULL) ? NULL : (int)round($value * 100);

		return [
			'items' => array_map(fn(Item $eItem) => self::getContentItem($eItem), $items),
			'discountValue' => $toCents($eSale['discountValue']),
			// Une colonne en float32 : seules ses quatre décimales comptent, le reste vient du stockage
			'discountPercentCalculated' => (int)round($eSale['discountPercentCalculated'] * 10000),
			'priceInitial' => $toCents($eSale['priceInitial']),
			'vatByRate' => array_map(fn(array $vatByRate) => [
				'vatRate' => (float)$vatByRate['vatRate'],
				'amountIncludingVat' => $toCents($vatByRate['amountIncludingVat']),
				'amountExcludingVat' => $toCents($vatByRate['amountExcludingVat']),
				'vat' => $toCents($vatByRate['vat']),
			], $eSale['vatByRate']),
			'vat' => $toCents($eSale['vat']),
			'priceIncludingVat' => $toCents($eSale['priceIncludingVat']),
			'priceExcludingVat' => $toCents($eSale['priceExcludingVat']),
		];

	}

	/** Les champs où le calcul du module ne rend pas ce que le serveur a écrit, avec les deux valeurs. */
	public static function compare(array $written, array $calculated): array {

		$gaps = [];

		foreach($written as $property => $value) {

			// Un taux rendu en entier par node (20) vaut le flottant que relit PHP (20.0)
			if($property === 'vatByRate') {
				$calculated[$property] = array_map(fn(array $vatByRate) => ['vatRate' => (float)$vatByRate['vatRate']] + $vatByRate, $calculated[$property]);
			}

			if($calculated[$property] !== $value) {
				$gaps[$property] = [
					'written' => $value,
					'calculated' => $calculated[$property],
				];
			}

		}

		return $gaps;

	}

	/**
	 * Fait calculer chaque vente de `$sales` par le module sous node, et rend chacune avec son calcul (`calculated`)
	 * et le refus du module (`refused`), l'un des deux à `NULL`, dans l'ordre de `$sales`. `$idle` et `$module` ne
	 * changent que pour le test, qui éprouve le délai sur un module qui ne rend jamais la main.
	 */
	public static function recalculateByNode(iterable $sales, int $idle = self::IDLE, string $module = self::MODULE): \Generator {

		$program = '
			const readline = require("node:readline");

			readline.createInterface({ input: process.stdin }).on("line", line => {

				const { id, input } = JSON.parse(line);
				let output;

				try {
					output = { id, calculated: SellingMarketCalculation.calculate(input), refused: null };
				} catch(error) {
					if(error.refused !== true) {
						throw error;
					}
					output = { id, calculated: null, refused: error.message };
				}

				process.stdout.write(JSON.stringify(output) + "\\n");

			});
		';

		$pending = [];

		$lines = (function() use ($sales, &$pending) {

			foreach($sales as $sale) {
				$pending[] = $sale;
				yield json_encode(['id' => $sale['id'], 'input' => $sale['input']])."\n";
			}

		})();

		foreach(self::runNode($program, $lines, $idle, $module) as $line) {

			$result = json_decode($line, TRUE);
			$sale = array_shift($pending);

			if(is_array($result) === FALSE or $sale === NULL or $result['id'] !== $sale['id']) {
				throw new \Exception('node rend une ligne qui ne suit pas les ventes envoyées : '.json_encode($result));
			}

			yield $sale + ['calculated' => $result['calculated'], 'refused' => $result['refused']];

		}

		if($pending !== []) {
			throw new \Exception('node n\'a pas rendu '.count($pending).' ventes');
		}

	}

	/**
	 * Fait jouer `$scenario` au module sous node, sur `$input` reçu par son entrée standard, et rend ce que le scénario
	 * passe à `emit()`, une seule fois. Le test s'en sert pour éprouver une méthode du module à part du calcul d'une
	 * vente, avec le même délai et les mêmes refus que le banc. `$setup` se joue avant le chargement du module, avec
	 * `context` en portée : un module qui lit le navigateur dès son chargement y reçoit ses doubles.
	 */
	public static function evaluateByNode(string $scenario, string $input, int $idle = self::IDLE, string $module = self::MODULE, string $class = self::CLASS_NAME, string $setup = ''): mixed {

		$program = '
			const emit = value => process.stdout.write(JSON.stringify(value) + "\\n");
			'.$scenario.'
		';

		$lines = iterator_to_array(self::runNode($program, [$input], $idle, $module, $class, $setup), FALSE);

		if(count($lines) !== 1) {
			throw new \Exception('node rend '.count($lines).' résultats au lieu d\'un');
		}

		return json_decode($lines[0], TRUE, flags: JSON_THROW_ON_ERROR);

	}

	/**
	 * Lance `$program` sous node, avec la classe `$class` chargée depuis `$module` et `readFileSync` en portée,
	 * lui écrit `$input` morceau par morceau et rend chaque ligne de sa sortie dès qu'elle arrive. La sortie se lit
	 * pendant que l'entrée s'écrit, sinon un tuyau plein de part et d'autre les ferait s'attendre.
	 *
	 * Rien ne se conclut sans node : un node absent, arrêté sur une erreur, muet plus de `$idle` secondes, ou qui écrit
	 * sur sa sortie d'erreur lève une exception qui le dit, et jamais une sortie vide qu'on lirait pour un accord.
	 */
	private static function runNode(string $program, iterable $input, int $idle, string $module, string $class = self::CLASS_NAME, string $setup = ''): \Generator {

		// Le contexte n'a d'autres globaux que ceux du langage : le chiffrement du navigateur s'y pose, celui de node
		// étant ailleurs que sur globalThis selon qu'il lit un fichier ou une ligne de commande
		$script = '
			const { readFileSync } = require("node:fs");
			const vm = require("node:vm");

			const context = vm.createContext({crypto: require("node:crypto").webcrypto, TextEncoder: TextEncoder});
			'.$setup.'
			vm.runInContext(readFileSync(process.argv[1], "utf8") + ";globalThis.'.$class.' = '.$class.';", context);

			const '.$class.' = context.'.$class.';

			'.$program.'
		';

		$process = proc_open(['node', '-e', $script, $module], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, NULL, ['PATH' => getenv('PATH')]);

		if(is_resource($process) === FALSE) {
			throw new \Exception('node ne se lance pas : le calcul de caisse se recalcule sous node, l\'installer sur la machine');
		}

		[$stdin, $stdout, $stderr] = $pipes;

		stream_set_blocking($stdin, FALSE);
		stream_set_blocking($stdout, FALSE);
		stream_set_blocking($stderr, FALSE);

		$iterator = (function() use ($input) { yield from $input; })();

		$buffer = '';
		$lines = '';
		$errors = '';
		$written = 0;
		$read = 0;
		$isInputOpen = TRUE;
		$isOutputOpen = TRUE;
		$isErrorsOpen = TRUE;
		$activityAt = hrtime(TRUE);

		try {

			while($isOutputOpen or $isErrorsOpen) {

				// Une tranche à la fois, assez pour ne jamais laisser node sans rien à lire
				while($isInputOpen and strlen($buffer) < 65536 and $iterator->valid()) {
					$buffer .= $iterator->current();
					$iterator->next();
					$written++;
				}

				if($isInputOpen and $buffer === '' and $iterator->valid() === FALSE) {
					fclose($stdin);
					$isInputOpen = FALSE;
				}

				$streams = array_values(array_filter([$isOutputOpen ? $stdout : NULL, $isErrorsOpen ? $stderr : NULL]));
				$write = ($isInputOpen and $buffer !== '') ? [$stdin] : [];
				$except = NULL;

				$ready = stream_select($streams, $write, $except, 1);

				if($ready === FALSE) {
					throw new \Exception('la lecture des tuyaux de node a échoué');
				}

				if($ready === 0) {

					if(hrtime(TRUE) - $activityAt > $idle * 1e9) {
						throw new \Exception('node n\'a rien lu ni rendu depuis '.$idle.' s, '.($written - $read).' envois sans réponse');
					}

					continue;

				}

				$activityAt = hrtime(TRUE);

				// node arrêté ne lit plus : ce qui reste ne partira pas, et ses deux sorties diront pourquoi. Un tuyau sans
				// lecteur se dit prêt à l'écriture, qui échoue alors en notice « Broken pipe ». Aucune lecture faite avant
				// l'écriture ne l'écarte, node pouvant s'arrêter entre les deux : l'échec se lit sur la valeur rendue, et
				// cette notice seule se tait
				if($write !== []) {

					// Sans masque : une erreur hors du masque irait au gestionnaire interne de PHP, et non à celui du cadriciel
					$previous = set_error_handler(function(int $level, string $message, string $file, int $line) use(&$previous): bool {

						if($level === E_NOTICE and str_contains($message, 'Broken pipe')) {
							return TRUE;
						}

						if($previous === NULL) {
							return FALSE;
						}

						return $previous($level, $message, $file, $line);

					});

					try {
						$length = fwrite($stdin, $buffer);
					} finally {
						restore_error_handler();
					}

					if($length === FALSE) {
						fclose($stdin);
						$isInputOpen = FALSE;
						$buffer = '';
					} else {
						$buffer = substr($buffer, $length);
					}

				}

				foreach($streams as $stream) {

					$chunk = fread($stream, 65536);

					if($stream === $stderr) {

						$errors .= $chunk;

						if(feof($stderr)) {
							$isErrorsOpen = FALSE;
						}

						continue;

					}

					$lines .= $chunk;

					while(($position = strpos($lines, "\n")) !== FALSE) {

						$line = substr($lines, 0, $position);
						$lines = substr($lines, $position + 1);
						$read++;

						yield $line;

					}

					if(feof($stdout)) {
						$isOutputOpen = FALSE;
					}

				}

			}

		} finally {

			if($isInputOpen) {
				fclose($stdin);
			}

			fclose($stdout);
			fclose($stderr);

			if($isOutputOpen or $isErrorsOpen) {
				proc_terminate($process);
			}

			$exitCode = proc_close($process);

		}

		if($exitCode !== 0) {
			throw new \Exception('node s\'est arrêté avec le code '.$exitCode.' : '.$errors);
		}

		if($errors !== '') {
			throw new \Exception('node a écrit sur sa sortie d\'erreur : '.$errors);
		}

		if($lines !== '') {
			throw new \Exception('node a laissé une ligne inachevée : '.substr($lines, 0, 200));
		}

	}

}
?>
