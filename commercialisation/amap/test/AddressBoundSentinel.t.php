<?php
namespace amap;

/**
 * Un élément du package lu par son identifiant dans l'adresse se rapproche de ce que l'adresse nomme.
 *
 * `/amap/{id}/souscriptions/{subscription}` nomme une AMAP, `/ferme/{id}/producteurs/{producer}/
 * souscriptions/{subscription}` un rattachement, et `XxxLib::getById(GET('…'))` lit l'élément par son
 * seul identifiant : rien dans le Lib ne sait de quelle adresse il vient. Le droit de l'élément ne
 * remplace pas le rapprochement, puisqu'il pèse qui lit et non où : un adhérent de deux AMAP ouvrait
 * dans l'espace de l'une sa souscription de l'autre (G10-18), et celui qui écrira la prochaine route
 * de ce type n'aura aucune raison d'y penser, la page s'affichant très bien sans.
 *
 * La règle : dans `commercialisation/amap/page/`, la fonction qui appelle `\amap\XxxLib::getById(GET(…))`
 * compare ensuite, dans la même fonction, à `$data->eStructure` ou à `$data->eProducer`, par `===`,
 * `!==` ou `->is()`. Une lecture qui n'a pas à l'être se déclare dans `UNBOUND` avec ce qui la borne
 * ailleurs.
 *
 * Ce que le détecteur ne voit pas : une lecture par `INPUT()` ou `POST()`, celle d'une route de
 * `ModulePage` dont l'adresse ne nomme ni AMAP ni rattachement et que seul le droit de l'élément
 * garde ; un accesseur déjà borné (`getByProducerAndId()`, `getByAmapAndId()`), qui n'a rien à
 * rapprocher ; un élément d'un autre package. Ce qu'il voit trop largement : une comparaison compte
 * dès qu'elle cite l'un des deux éléments de l'adresse, même si elle porte sur autre chose que
 * l'élément lu.
 *
 * Inventaire dérivé du code seul : le code fait foi, et une lecture apparue se borne dans sa route
 * avant de songer à la déclarer.
 *
 * Lancement : dev/test package=amap file=AddressBoundSentinel
 */
class AddressBoundSentinelTest extends \dev\SentinelTest {

	const DIRECTORY = 'commercialisation/amap/page/';

	/**
	 * Les lectures par identifiant d'adresse que leur fonction ne rapproche de rien, avec ce qui les
	 * borne ailleurs. Vide au 2026-10-14 : les deux fiches d'une souscription se rapprochent, l'une
	 * de l'AMAP, l'autre du rattachement.
	 */
	const UNBOUND = [];

	/** Ce que l'adresse nomme, tel que les routes du package le posent sur `$data`. */
	const ADDRESS_ELEMENTS = ['eStructure', 'eProducer'];

	private int $reads = 0;

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.p.php') as $file => $path) {

			if(str_starts_with($file, self::DIRECTORY) === FALSE) {
				continue;
			}

			$tokens = \dev\SentinelLib::getTokens(file_get_contents($path));

			$this->reads += count(self::findReads($tokens));

			foreach(self::findUnboundReads($tokens) as $read => $line) {
				$this->addFoundKey('unbound', $file, $read, $line);
			}

		}

	}

	public function testReadsByAddressAreBound(): void {

		$this->assertTrue($this->reads > 0, 'aucune lecture `\\amap\\XxxLib::getById(GET(…))` relevée dans '.self::DIRECTORY.' : le balayage ne reconnaît plus la forme, et la règle serait verte sans rien regarder');

		$this->assertDeclared('unbound', self::UNBOUND, 'élément lu par son identifiant dans l\'adresse sans être rapproché de l\'AMAP ou du rattachement qu\'elle nomme, à comparer à $data->eStructure ou $data->eProducer dans la route, ou à déclarer dans UNBOUND avec ce qui le borne ailleurs');

	}

	public function testDetectors(): void {

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new Page()
				->get('/amap/{id@int}/libre/{subscription@int}', function($data) {
					$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate('isAmap');
					$data->eSubscription = \amap\SubscriptionLib::getById(GET('subscription'))->validate('canFollow');
					throw new ViewAction($data);
				})
				->get('/amap/{id@int}/avant/{contract@int}', function($data) {
					$data->eStructure = \structure\StructureLib::getById(GET('id'));
					if($data->eStructure['id'] === 0) {
						throw new NotExistsAction();
					}
					$data->eContract = \amap\ContractLib::getById(GET('contract'));
					throw new ViewAction($data);
				})
				->get('/amap/{id@int}/borne/{subscription@int}', function($data) {
					$data->eStructure = \structure\StructureLib::getById(GET('id'));
					$data->eSubscription = \amap\SubscriptionLib::getById(GET('subscription'));
					if($data->eSubscription['contract']['producer']['amap']['id'] !== $data->eStructure['id']) {
						throw new NotExistsAction('amap\Subscription');
					}
					throw new ViewAction($data);
				});
			$read = function($data) {
				$data->eDistribution = \amap\DistributionLib::getById(GET('distribution'));
				if($data->eDistribution['producer']->is($data->eProducer) === FALSE) {
					throw new NotExistsAction();
				}
			};
			$readReversed = function($data) {
				$data->eDuty = \amap\DutyLib::getById(GET('duty'));
				if($data->eStructure['id'] !== $data->eDuty['amap']['id']) {
					throw new NotExistsAction();
				}
			};
			new \amap\SubscriptionPage()
				->getCreateElement(fn($data) => \amap\SubscriptionLib::getById(INPUT('subscription')))
				->read('product', function($data) {
					$data->eProduct = \product\ProductLib::getById(GET('product'));
				});
			PHP);

		$this->assertEquals(
			['SubscriptionLib::getById(GET(\'subscription\'))' => 5, 'ContractLib::getById(GET(\'contract\'))' => 13],
			self::findUnboundReads($tokens),
			'le détecteur ne relève plus la lecture sans rapprochement, ou la comparaison écrite avant la lecture, ou relève à tort une lecture rapprochée par !== d\'un côté ou de l\'autre ou par ->is(), une lecture par INPUT() ou celle d\'un autre package'
		);

		$this->assertEquals(5, count(self::findReads($tokens)), 'le détecteur ne compte plus les cinq lectures du package par GET()');

	}

	/**
	 * Les lectures que leur fonction ne rapproche de rien après elles, par leur appel. La seconde du
	 * même appel dans un fichier se distingue par son rang.
	 *
	 * @return array<string, int>
	 */
	public static function findUnboundReads(array $tokens): array {

		$unbound = [];

		foreach(self::findReads($tokens) as $position => $read) {

			if(self::isBound($tokens, $position, self::getFunctionEnd($tokens, $position))) {
				continue;
			}

			$key = $read;

			for($rank = 2; array_key_exists($key, $unbound); $rank++) {
				$key = $read.' ('.$rank.')';
			}

			$unbound[$key] = $tokens[$position][2];

		}

		return $unbound;

	}

	/**
	 * Les appels `\amap\XxxLib::getById(GET('…'))`, par la position de leur classe.
	 *
	 * @return array<int, string>
	 */
	private static function findReads(array $tokens): array {

		$reads = [];

		foreach($tokens as $position => $token) {

			if(
				$token[0] !== T_NAME_FULLY_QUALIFIED or
				str_starts_with($token[1], '\\amap\\') === FALSE or
				str_ends_with($token[1], 'Lib') === FALSE or
				($tokens[$position + 1][0] ?? NULL) !== T_DOUBLE_COLON or
				($tokens[$position + 2][1] ?? NULL) !== 'getById' or
				($tokens[$position + 3][0] ?? NULL) !== '(' or
				($tokens[$position + 4][1] ?? NULL) !== 'GET' or
				($tokens[$position + 5][0] ?? NULL) !== '(' or
				($tokens[$position + 6][0] ?? NULL) !== T_CONSTANT_ENCAPSED_STRING
			) {
				continue;
			}

			$reads[$position] = substr($token[1], strlen('\\amap\\')).'::getById(GET('.$tokens[$position + 6][1].'))';

		}

		return $reads;

	}

	/**
	 * La fin de la fonction la plus proche qui contient la position : c'est elle qui lit, donc elle
	 * qui rapproche. Hors de toute fonction, la fin du fichier.
	 */
	private static function getFunctionEnd(array $tokens, int $position): int {

		$end = count($tokens) - 1;
		$start = -1;

		foreach($tokens as $index => $token) {

			if($index > $position) {
				break;
			}

			if($token[0] !== T_FUNCTION) {
				continue;
			}

			$opening = $index;

			while($opening < count($tokens) - 1 and $tokens[$opening][0] !== '{') {
				$opening++;
			}

			$closing = \dev\SentinelLib::getClosing($tokens, $opening);

			if($opening < $position and $position < $closing and $index > $start) {
				$start = $index;
				$end = $closing;
			}

		}

		return $end;

	}

	/**
	 * Une comparaison à l'un des éléments de l'adresse, entre la lecture et la fin de sa fonction :
	 * `->is($data->eProducer)`, ou `$data->eStructure` dans une instruction qui porte `===` ou `!==`.
	 */
	private static function isBound(array $tokens, int $from, int $to): bool {

		for($index = $from; $index < $to; $index++) {

			if(
				$tokens[$index][0] !== T_VARIABLE or
				$tokens[$index][1] !== '$data' or
				($tokens[$index + 1][0] ?? NULL) !== T_OBJECT_OPERATOR or
				in_array($tokens[$index + 2][1] ?? NULL, self::ADDRESS_ELEMENTS, TRUE) === FALSE
			) {
				continue;
			}

			if(($tokens[$index - 1][0] ?? NULL) === '(' and ($tokens[$index - 2][1] ?? NULL) === 'is') {
				return TRUE;
			}

			// L'élément de l'adresse s'écrit d'un côté ou de l'autre de la comparaison : l'instruction se
			// lit vers l'arrière puis vers l'avant, jusqu'à ce qui la borne.
			foreach([-1, 1] as $step) {

				for($near = $index + $step; $near > $from and $near < $to and in_array($tokens[$near][0], [';', '{', '}'], TRUE) === FALSE; $near += $step) {

					if($tokens[$near][0] === T_IS_IDENTICAL or $tokens[$near][0] === T_IS_NOT_IDENTICAL) {
						return TRUE;
					}

				}

			}

		}

		return FALSE;

	}

}
?>
