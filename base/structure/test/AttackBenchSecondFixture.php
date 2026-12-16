<?php
namespace structure;

/**
 * Le second élément d'une route, pour un banc d'attaque (`AttackBenchFixture`, dont la classe fait aussi `use`) :
 * `AttackBenchFixture` poste l'élément de A, sur lequel la page refuse B d'abord. Ici, B joue la route sur un élément de
 * sa structure, qu'il a le droit d'écrire, et y poste en second un élément pris chez A : un règlement, un client, une
 * date, un catalogue. Seule la borne de ce second élément peut alors l'arrêter.
 *
 * Chaque champ de `getSecondElements()` se joue deux fois, par l'administrateur de B, avec `structure` à B :
 * - l'attaque, avec le second élément de A à la place de celui de B. Elle doit être refusée par la borne déclarée, sans
 *   aucune requête d'écriture, et ce que la route écrit de l'élément de A se relit identique en base ;
 * - le contre-témoin, la même requête avec le second élément de B. Il doit aller au bout de l'action, et une route
 *   d'écriture doit changer ce que le banc relit, sans quoi la relecture de l'attaque ne verrait aucune brèche.
 *
 * Les deux requêtes ne diffèrent que par le second élément : un refus de l'attaque ne peut pas tenir à l'état de
 * l'élément de B ni au reste de la saisie. Un refus qui ne porte pas la borne déclarée échoue, comme une réponse de succès
 * qui n'écrit rien : ni l'un ni l'autre ne disent que la borne tient. Un échec de `build()` peut porter d'autres codes avec
 * le sien.
 *
 * Un second élément qui vit dans la base de sa structure n'entre pas ici : B ne peut pas désigner une ligne d'une autre base.
 *
 * Une liste que la page filtre sans refuser (les clients ou les groupes à qui une offre, un moyen de paiement ou une
 * boutique se limite) se joue autrement, une seule fois : B poste son élément et celui de A dans la même liste. La route
 * doit aller au bout, inscrire l'élément de B et laisser celui de A hors de ce que le banc relit. L'élément de B y tient
 * lieu de contre-témoin : sans lui, une route qui n'écrirait rien passerait pour une borne tenue.
 *
 * Une liste que la page refuse dès qu'un de ses éléments n'est pas de la structure se joue aussi mêlée, une seule fois :
 * l'élément de B et celui de A dans la même requête. La borne doit la refuser entière, sans écriture, et l'élément de B se
 * relire inchangé : un refus qui viendrait après l'écriture de B laisserait une liste à moitié prise.
 *
 * Un même champ s'éprouve sur plusieurs chemins par une variante, `champ#variante` : seul ce qui précède `#` se poste, et
 * la variante dit à `createSecondInput()` quel décor monter (une boutique personnelle, puis collective).
 *
 * Une lecture qui ignore l'élément de A sans refuser (un filtre parmi les éléments de la structure ouverte) se joue en
 * deux requêtes comme un refus, mais chacune doit aller au bout : la donnée que la page prépare pour sa vue ne doit
 * contenir l'élément de A nulle part, et celle du contre-témoin doit contenir l'élément de B, sans quoi l'absence de
 * celui de A ne prouverait rien. Elle ne voit ni une valeur tirée de l'élément de A et rangée seule (un nom, un montant),
 * ni un objet qui n'est ni un élément, ni une collection, ni un `stdClass`, ni ce que la vue irait lire elle-même : elle
 * convient à une page qui choisit l'élément posté dans une liste de la structure ouverte.
 *
 * Une borne qui tient à la structure ouverte, et non au compte, se rejoue aussi par un compte membre des deux structures
 * (`getSecondElementsMemberOfBoth()`) : sans cela, le droit de lire ou d'écrire l'élément de A, que B n'a pas, refuserait
 * encore l'attaque une fois la borne retirée, et le banc ne verrait pas qu'elle manque à qui a ce droit.
 *
 * La classe de test hérite d'un décor qui monte ses couches par `once()`.
 */
trait AttackBenchSecondFixture {

	/** La borne d'une liste qui écarte l'élément de A sans refuser la requête : `[self::SECOND_DISCARDED, méthode, code]`. */
	const SECOND_DISCARDED = 'discarded';

	/** La borne d'une liste refusée entière quand elle mêle l'élément de B et celui de A : `[self::SECOND_MIXED, borne]`. */
	const SECOND_MIXED = 'mixed';

	/** La borne d'une lecture qui ignore l'élément de A sans refuser la requête : `[self::SECOND_IGNORED, fichier ou méthode, code]`. */
	const SECOND_IGNORED = 'ignored';

	/**
	 * Les seconds éléments éprouvés, route => [champ => borne]. La borne est celle qui refuse l'élément de A :
	 * - `property structure`, `canRead` : le contrôle que le refus nomme avec le module et l'identifiant de l'élément de A,
	 *   ou, sur un formulaire de création, avec le module de l'élément neuf, dont le droit de création lit l'élément de A ;
	 * - `Sale::customer.required` : le code de l'échec que `build()` rend ;
	 * - `[fichier, code]`, ou `[fichier, code, décalage]` : la ligne de la page ou du Lib qui arrête la requête sans nommer
	 *   de contrôle (`isThrownAt()`), par un refus ou par une erreur PHP sur l'élément qu'elle n'a pas trouvé ;
	 * - `[self::SECOND_DISCARDED, 'Classe::méthode', code]` : le code de la méthode qui écarte l'élément de A d'une liste
	 *   sans refuser. Rien ne lève : le banc vérifie que la méthode porte ce code, et seule une mutation montre que c'est
	 *   lui qui écarte ;
	 * - `[self::SECOND_MIXED, borne]` : une borne de refus ci-dessus, ni `SECOND_DISCARDED` ni une autre liste mêlée, qui
	 *   refuse la liste mêlée entière ;
	 * - `[self::SECOND_IGNORED, fichier ou 'Classe::méthode', code]` : le code de la page ou de la méthode qui ignore
	 *   l'élément de A dans une lecture, que le banc vérifie présent une seule fois, et que seule une mutation montre être
	 *   celui qui l'ignore.
	 *
	 * @return array<string, array<string, string|array{string, string|array, 2?: int|string}>>
	 */
	abstract protected static function getSecondElements(): array;

	/**
	 * Une requête complète de la route `$key` sous `$this->eStructure`, telle que sa page l'accepte, ses éléments neufs
	 * posés en `\Element`. Appelée sous la structure de A puis sous celle de B : l'attaque prend la requête de B, et
	 * `$field` dans celle de A.
	 */
	abstract protected function createSecondInput(string $key, string $field): array;

	/**
	 * La valeur postée pour le second élément : son identifiant en chaîne, comme un formulaire, ou la forme sous laquelle la page le reçoit quand elle
	 * l'attend dans une chaîne (`sale-12`).
	 */
	protected function encodeSecond(string $field, \Element $eElement): ?string {
		return $eElement->empty() ? NULL : (string)$eElement['id'];
	}

	/** Ce que la route écrit du second élément ailleurs que sur sa ligne, relu avec elle dans la base de B : le nombre de lignes qui le désignent. */
	protected function getSecondTrace(string $key, string $field, \Element $eElement): array {
		return [];
	}

	/**
	 * Les champs de `getSecondElements()` rejoués aussi par l'administrateur de B devenu membre de A, avec le rôle de
	 * l'administrateur de A, route => [champ] : ceux dont la borne compare l'élément à la structure ouverte, et que le
	 * droit de B sur l'élément de A ne doit pas remplacer.
	 *
	 * @return array<string, string[]>
	 */
	protected static function getSecondElementsMemberOfBoth(): array {
		return [];
	}

	/** Les couches paresseuses du décor (`once()`) se montent une fois par structure. */
	protected function once(string $key, \Closure $build): mixed {
		return parent::once(($this->eStructure['id'] === FixtureLib::F1) ? $key : $this->eStructure['id'].'-'.$key, $build);
	}

	public function testSeconds(): void {

		if($this->assertDecorPresent($this->eUserAttacker->notEmpty(), 'l\'administrateur de F2 du décor') === FALSE) {
			return;
		}

		$routes = [];

		foreach($this->getPackageRoutes() as $route) {
			$routes[$route['request'].':'.$route['name']] = $route;
		}

		$this->assertEquals([], array_values(array_diff(array_keys(static::getSecondElements()), array_keys($routes))), 'des routes de getSecondElements() n\'existent plus');

		$this->visitAttacker();

		foreach(array_intersect_key(static::getSecondElements(), $routes) as $key => $bounds) {

			foreach($bounds as $field => $bound) {

				if($this->attackSecond(['key' => $key] + $routes[$key], $field, $bound) === FALSE) {
					return;
				}

			}

		}

	}

	/**
	 * L'administrateur de B rejoint A dans la transaction, avec le rôle de l'administrateur de A, puis rejoue les champs
	 * de `getSecondElementsMemberOfBoth()`. Les adhésions mémoïsées du processus se vident avant et après : les méthodes
	 * suivantes du banc doivent retrouver un B qui n'est pas membre de A.
	 */
	public function testSecondsMemberOfBoth(): void {

		$elements = static::getSecondElementsMemberOfBoth();

		if($elements === []) {
			return;
		}

		if($this->assertDecorPresent($this->eUserAttacker->notEmpty(), 'l\'administrateur de F2 du décor') === FALSE) {
			return;
		}

		$routes = [];

		foreach($this->getPackageRoutes() as $route) {
			$routes[$route['request'].':'.$route['name']] = $route;
		}

		try {

			$this->joinForeignStructure();

			// Après l'adhésion, dont le cache vidé relit la visite en base : celle qu'une méthode précédente a datée y est
			// défaite avec sa transaction, et la première page la daterait comme une écriture de la route
			$this->visitAttacker();

			foreach($elements as $key => $fields) {

				foreach($fields as $field) {

					$this->assertTrue(isset(static::getSecondElements()[$key][$field]), $key.' : le champ `'.$field.'` de getSecondElementsMemberOfBoth() n\'est pas déclaré dans getSecondElements()');

					if(
						isset(static::getSecondElements()[$key][$field], $routes[$key]) and
						$this->attackSecond(['key' => $key] + $routes[$key], $field, static::getSecondElements()[$key][$field], ', membre des deux structures') === FALSE
					) {
						return;
					}

				}

			}

		} finally {
			MemberLib::clearCache();
		}

	}

	/** L'adhésion de l'administrateur de B à A, sur le rôle de l'administrateur de A, puis le droit relu sous son compte. */
	private function joinForeignStructure(): void {

		$eStructureForeign = StructureLib::getById(FixtureLib::F1);

		$eMemberWitness = Member::model()
			->select(['role'])
			->whereStructure($eStructureForeign)
			->whereUser($this->eUserWitness)
			->whereStatus(Member::IN)
			->get();

		// Sans build() : il jugerait que le rôle est l'un de ceux de la structure (étape `known`), ce que le rôle de
		// l'administrateur de A, relu sur son adhésion, est par construction
		MemberLib::create(new Member([
			'user' => $this->eUserAttacker,
			'structure' => $eStructureForeign,
			'role' => $eMemberWitness['role'],
			'status' => Member::IN,
		]));

		MemberLib::clearCache();

		// Une adhésion refusée annule toute la pile, transaction du test comprise (`MemberLib::create()`)
		if($this->assertTransaction('adhésion de l\'administrateur de B à A') === FALSE) {
			throw new \LogicException('l\'adhésion de l\'administrateur de B à A a perdu la transaction du test, le banc s\'arrête');
		}

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($this->eUserAttacker);

		try {
			$this->assertTrue($eStructureForeign->canManage(), 'l\'administrateur de B administre A le temps de la méthode');
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	/** Joue l'attaque puis le contre-témoin. Rend FALSE quand la transaction du test est perdue. */
	private function attackSecond(array $route, string $field, string|array $bound, string $who = ''): bool {

		$label = $route['key'].' (second élément `'.$field.'`'.$who.')';
		$posted = self::getPostedField($field);

		if(is_array($bound) and $bound[0] === self::SECOND_DISCARDED) {
			return $this->attackSecondDiscarded($route, $field, $bound[1], $bound[2], $label);
		}

		if(is_array($bound) and $bound[0] === self::SECOND_IGNORED) {
			return $this->attackSecondIgnored($route, $field, $bound[1], $bound[2], $label);
		}

		$isMixed = (is_array($bound) and $bound[0] === self::SECOND_MIXED);

		if($isMixed) {
			$bound = $bound[1];
		}

		$inputForeign = $this->createInputUnder(FixtureLib::F1, $route['key'], $field);
		$input = $this->createInputUnder(FixtureLib::F2, $route['key'], $field);

		$eElementForeign = self::getSecond($inputForeign[$posted]);
		$eElement = self::getSecond($input[$posted]);

		$this->assertFalse($this->isInStructureDatabase($eElementForeign->getModule()), $label.' : l\'élément vit dans la base de sa structure, son absence chez B le refuserait sans éprouver de borne');

		$before = $this->readSecond($route['key'], $field, $eElementForeign);
		$beforeOwn = $this->readSecond($route['key'], $field, $eElement);

		$this->assertTrue($before[0] !== NULL, $label.' : l\'élément de A n\'existe pas en base avant l\'attaque');

		if($isMixed) {
			$this->assertTrue(is_array($input[$posted]) and is_array($inputForeign[$posted]), $label.' : une liste mêlée vaut pour une liste');
			$attack = [$posted => [...$input[$posted], ...$inputForeign[$posted]]];
		} else {
			$attack = [$posted => $inputForeign[$posted]];
		}

		[$thrown, $writes] = $this->replaySecond($route, $attack + $input);
		$text = $this->describeThrown($thrown);
		$isRefused = $this->isRefusedByBound($route, $thrown, $eElementForeign, $bound);

		if($this->assertTransaction($label) === FALSE) {
			return FALSE;
		}

		$this->assertEquals($before, $this->readSecond($route['key'], $field, $eElementForeign), $label.' : brèche, B écrit l\'élément de A et obtient '.$text);

		// Une lecture qui va au bout avec l'élément de A s'en sert, que sa vue le reçoive tel quel ou en tire ce qu'elle
		// montre : rien ne change en base, la réponse seule le dit
		if(self::getReplayMethod($route) === 'GET' and $thrown instanceof \Action and ($thrown instanceof \NotAction) === FALSE and ($thrown instanceof \FailAction) === FALSE) {
			$this->assertFail($label.' : brèche, B lit l\'élément de A'.(self::readsElement($thrown, $eElementForeign) ? '' : ', dont la page tire sa vue sans l\'y passer').' et obtient '.$text);
		} else {
			$this->assertTrue($isRefused, $label.' : la borne '.json_encode($bound, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).' ne refuse pas l\'élément de A, B obtient '.$text);
		}
		$this->assertEquals(0, $writes, $label.' : des requêtes d\'écriture partent avant le refus, '.$text);

		if($isMixed) {
			$this->assertEquals($beforeOwn, $this->readSecond($route['key'], $field, $eElement), $label.' : la liste mêlée est refusée après avoir pris l\'élément de B, '.$text);
		}

		$before = $this->readSecond($route['key'], $field, $eElement);

		[$thrown] = $this->replaySecond($route, $input);
		$text = $this->describeThrown($thrown);

		if($this->assertTransaction($label.' (contre-témoin)') === FALSE) {
			return FALSE;
		}

		$this->assertTrue($thrown instanceof \Action and ($thrown instanceof \NotAction) === FALSE and ($thrown instanceof \FailAction) === FALSE, $label.' : B ne va pas au bout avec son propre élément, le refus de celui de A ne prouve rien : '.$text);

		if(self::getReplayMethod($route) === 'POST') {
			$this->assertTrue($this->readSecond($route['key'], $field, $eElement) !== $before, $label.' : B va au bout avec son propre élément sans que getSecondTrace() ni sa ligne changent, la relecture ne verrait pas une brèche : '.$text);
		}

		return TRUE;

	}

	/**
	 * La liste qui mêle l'élément de B et celui de A, postée une fois. Rend FALSE quand la transaction du test est
	 * perdue.
	 */
	private function attackSecondDiscarded(array $route, string $field, string $method, string $code, string $label): bool {

		// `new \ReflectionMethod()` sur 'Classe::méthode' est dépréciée depuis PHP 8.4
		$reflection = \ReflectionMethod::createFromMethodName($method);
		$lines = array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1);

		$this->assertTrue(str_contains(implode('', $lines), $code), $label.' : '.$method.'() ne porte plus la borne déclarée');

		$inputForeign = $this->createInputUnder(FixtureLib::F1, $route['key'], $field);
		$input = $this->createInputUnder(FixtureLib::F2, $route['key'], $field);

		$posted = self::getPostedField($field);

		$this->assertTrue(is_array($input[$posted]) and is_array($inputForeign[$posted]), $label.' : une borne qui écarte vaut pour une liste');

		$eElementForeign = self::getSecond($inputForeign[$posted]);
		$eElement = self::getSecond($input[$posted]);

		$this->assertFalse($this->isInStructureDatabase($eElementForeign->getModule()), $label.' : l\'élément vit dans la base de sa structure, son absence chez B l\'écarterait sans éprouver de borne');

		$beforeForeign = $this->readSecond($route['key'], $field, $eElementForeign);
		$before = $this->readSecond($route['key'], $field, $eElement);

		$this->assertTrue($beforeForeign[0] !== NULL, $label.' : l\'élément de A n\'existe pas en base avant l\'attaque');

		[$thrown] = $this->replaySecond($route, [$posted => [...$input[$posted], ...$inputForeign[$posted]]] + $input);
		$text = $this->describeThrown($thrown);

		if($this->assertTransaction($label) === FALSE) {
			return FALSE;
		}

		$this->assertTrue($thrown instanceof \Action and ($thrown instanceof \NotAction) === FALSE and ($thrown instanceof \FailAction) === FALSE, $label.' : la liste qui mêle l\'élément de B et celui de A ne va pas au bout, la borne déclarée écarte sans refuser : '.$text);
		$this->assertEquals($beforeForeign, $this->readSecond($route['key'], $field, $eElementForeign), $label.' : brèche, B inscrit l\'élément de A et obtient '.$text);
		$this->assertTrue($this->readSecond($route['key'], $field, $eElement) !== $before, $label.' : la liste ne garde pas l\'élément de B, l\'absence de celui de A ne prouve rien : '.$text);

		return TRUE;

	}

	/**
	 * La lecture qui ignore l'élément de A : l'attaque et le contre-témoin vont au bout, la donnée de la vue ne contient
	 * l'élément de A nulle part et contient celui de B. Rend FALSE quand la transaction du test est perdue.
	 */
	private function attackSecondIgnored(array $route, string $field, string $where, string $code, string $label): bool {

		if(str_contains($where, '::')) {
			// `new \ReflectionMethod()` sur 'Classe::méthode' est dépréciée depuis PHP 8.4
			$reflection = \ReflectionMethod::createFromMethodName($where);
			$text = implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
		} else {
			$text = file_get_contents(LIME_DIRECTORY.'/'.$where);
		}

		// Une seconde occurrence garderait l'ancre vraie quand la première, celle qui ignore, disparaît
		$this->assertEquals(1, substr_count($text, $code), $label.' : '.$where.' doit porter la borne déclarée une fois');

		$inputForeign = $this->createInputUnder(FixtureLib::F1, $route['key'], $field);
		$input = $this->createInputUnder(FixtureLib::F2, $route['key'], $field);

		$eElementForeign = self::getSecond($inputForeign[$field]);
		$eElement = self::getSecond($input[$field]);

		$this->assertFalse($this->isInStructureDatabase($eElementForeign->getModule()), $label.' : l\'élément vit dans la base de sa structure, son absence chez B l\'ignorerait sans éprouver de borne');
		$this->assertTrue(self::getReplayMethod($route) === 'GET', $label.' : une borne qui ignore sans refuser se juge sur une lecture');

		[$thrown, $writes] = $this->replaySecond($route, [$field => $inputForeign[$field]] + $input);
		$text = $this->describeThrown($thrown);

		if($this->assertTransaction($label) === FALSE) {
			return FALSE;
		}

		$this->assertTrue($thrown instanceof \ViewAction, $label.' : la lecture avec l\'élément de A ne va pas au bout, la borne déclarée ignore sans refuser : '.$text);
		$this->assertFalse(self::readsElement($thrown, $eElementForeign), $label.' : brèche, B lit l\'élément de A et obtient '.$text);
		$this->assertEquals(0, $writes, $label.' : des requêtes d\'écriture partent pendant la lecture, '.$text);

		[$thrown] = $this->replaySecond($route, $input);
		$text = $this->describeThrown($thrown);

		if($this->assertTransaction($label.' (contre-témoin)') === FALSE) {
			return FALSE;
		}

		$this->assertTrue($thrown instanceof \ViewAction and self::readsElement($thrown, $eElement), $label.' : B ne lit pas son propre élément, l\'absence de celui de A ne prouve rien : '.$text);

		return TRUE;

	}

	/**
	 * L'élément est quelque part dans la donnée que la page passe à sa vue, à toute profondeur. `ViewAction` garde cette
	 * donnée sans la rendre lisible : la réflexion la lit.
	 */
	private static function readsElement(\Throwable $thrown, \Element $eElement): bool {

		if(($thrown instanceof \ViewAction) === FALSE) {
			return FALSE;
		}

		$seen = new \SplObjectStorage();
		$values = [new \ReflectionProperty(\ViewAction::class, 'data')->getValue($thrown)];

		while($values !== []) {

			$value = array_pop($values);

			if(is_object($value)) {

				if($seen->offsetExists($value)) {
					continue;
				}

				$seen->offsetSet($value);

				if($value instanceof \Element and $value->is($eElement)) {
					return TRUE;
				}

				// Un élément et une collection se lisent par copie, sans déplacer le curseur d'une boucle en cours. La copie
				// d'une collection est prise à `ArrayIterator`, la sienne rendant chaque élément en tableau
				if($value instanceof \ArrayIterator) {
					$value = new \ReflectionMethod(\ArrayIterator::class, 'getArrayCopy')->invoke($value);
				} else if($value instanceof \ArrayObject) {
					$value = $value->getArrayCopy();
				} else if($value instanceof \stdClass) {
					$value = get_object_vars($value);
				} else {
					$value = [];
				}

			}

			if(is_array($value)) {
				array_push($values, ...array_values($value));
			}

		}

		return FALSE;

	}

	private function createInputUnder(int $structure, string $key, string $field): array {

		$eStructure = $this->eStructure;

		$this->connectStructure($structure);
		$this->eStructure = StructureLib::getById($structure);

		try {
			return $this->createSecondInput($key, $field);
		} finally {
			$this->eStructure = $eStructure;
			$this->connectStructure($eStructure['id']);
		}

	}

	/** @return array{\Throwable, int} */
	private function replaySecond(array $route, array $input): array {

		// Un formulaire poste des chaînes, et une page peut refuser un identifiant d'un autre type (`WalletLib::getForCreditByIds()`) :
		// `encodeSecond()` les écrit, champ par champ
		foreach($input as $field => &$values) {

			if($values instanceof \Element) {
				$values = $this->encodeSecond($field, $values);
			} else if(is_array($values)) {
				array_walk_recursive($values, function(mixed &$value) use($field) {
					if($value instanceof \Element) {
						$value = $this->encodeSecond($field, $value);
					}
				});
			}

		}

		unset($values);

		return $this->replayAttack($route, self::getReplayMethod($route), $this->eUserAttacker, $input + ['structure' => FixtureLib::F2], []);

	}

	/** Le champ que la page reçoit, sans la variante. */
	protected static function getPostedField(string $field): string {
		return strstr($field, '#', TRUE) ?: $field;
	}

	/** L'élément d'un champ, seul ou dans la liste que la route attend. */
	private static function getSecond(\Element|array $value): \Element {
		return is_array($value) ? $value[array_key_first($value)] : $value;
	}

	private function readSecond(string $key, string $field, \Element $eElement): array {

		$this->connectStructure(FixtureLib::F2);

		try {

			return [
				$this->getFingerprint($eElement->getModule(), $eElement, FALSE),
				$this->getSecondTrace($key, $field, $eElement),
			];

		} finally {
			$this->connectStructure($this->eStructure['id']);
		}

	}

	private function isRefusedByBound(array $route, \Throwable $thrown, \Element $eElement, string|array $bound): bool {

		if(is_array($bound)) {

			// La ligne peut porter plusieurs contrôles : celui que le refus nomme est un droit ou un état, pas l'élément introuvable
			if($thrown instanceof \NotAction and str_contains($this->getRefusedText($thrown) ?? '', 'can not validate')) {
				return FALSE;
			}

			return (($thrown instanceof \NotAction or ($thrown instanceof \Action) === FALSE) and $this->isThrownAt($thrown, ...$bound));

		}

		if($thrown instanceof \FailAction) {
			return $thrown->getFailWatch()->has($bound);
		}

		// Un formulaire de création refuse l'élément neuf qu'il prépare, sans identifiant (`isRefusedByCreation()`), quand
		// le droit de le créer porte sur le second élément : le contrôle refusé doit être la borne déclarée
		if($this->isRefusedByCreation($route, $thrown)) {
			return str_ends_with($this->getRefusedText($thrown) ?? '', '(can not validate '.$bound.')');
		}

		return (
			$thrown instanceof \NotAction and
			str_ends_with($this->getRefusedText($thrown) ?? '', $eElement->getModule().' #'.$eElement['id'].' (can not validate '.$bound.')')
		);

	}

}
?>
