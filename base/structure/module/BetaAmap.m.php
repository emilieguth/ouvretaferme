<?php
namespace structure;

abstract class BetaAmapElement extends \Element {

	use \FilterElement;

	private static ?BetaAmapModel $model = NULL;

	const LESS_30 = 'less-30';
	const FROM_30 = 'from-30';
	const FROM_60 = 'from-60';
	const FROM_100 = 'from-100';

	public static function getSelection(): array {
		return BetaAmap::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): BetaAmapModel {
		if(self::$model === NULL) {
			self::$model = new BetaAmapModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('BetaAmap::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class BetaAmapModel extends \ModuleModel {

	protected string $module = 'structure\BetaAmap';
	protected string $package = 'structure';
	protected string $table = 'structureBetaAmap';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'user' => ['element32', 'user\User', 'unique' => TRUE, 'cast' => 'element'],
			'amapName' => ['text8', 'min' => 1, 'max' => 100, 'collate' => 'general', 'cast' => 'string'],
			'tool' => ['text8', 'min' => 1, 'max' => 200, 'collate' => 'general', 'cast' => 'string'],
			'size' => ['enum', [\structure\BetaAmap::LESS_30, \structure\BetaAmap::FROM_30, \structure\BetaAmap::FROM_60, \structure\BetaAmap::FROM_100], 'cast' => 'enum'],
			'reactive' => ['bool', 'cast' => 'bool'],
			'discord' => ['bool', 'cast' => 'bool'],
			'discordName' => ['text8', 'min' => 2, 'max' => 32, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'expectations' => ['text16', 'min' => 0, 'max' => 5000, 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'user', 'amapName', 'tool', 'size', 'reactive', 'discord', 'discordName', 'expectations', 'createdAt'
		]);

		$this->propertiesToModule += [
			'user' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['user']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'user' :
				return \user\ConnectionLib::getOnline();

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'size' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): BetaAmapModel {
		return parent::select(...$fields);
	}

	public function where(...$data): BetaAmapModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): BetaAmapModel {
		return $this->where('id', ...$data);
	}

	public function whereUser(...$data): BetaAmapModel {
		return $this->where('user', ...$data);
	}

	public function whereAmapName(...$data): BetaAmapModel {
		return $this->where('amapName', ...$data);
	}

	public function whereTool(...$data): BetaAmapModel {
		return $this->where('tool', ...$data);
	}

	public function whereSize(...$data): BetaAmapModel {
		return $this->where('size', ...$data);
	}

	public function whereReactive(...$data): BetaAmapModel {
		return $this->where('reactive', ...$data);
	}

	public function whereDiscord(...$data): BetaAmapModel {
		return $this->where('discord', ...$data);
	}

	public function whereDiscordName(...$data): BetaAmapModel {
		return $this->where('discordName', ...$data);
	}

	public function whereExpectations(...$data): BetaAmapModel {
		return $this->where('expectations', ...$data);
	}

	public function whereCreatedAt(...$data): BetaAmapModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class BetaAmapCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): BetaAmap {

		$e = new BetaAmap();

		if(empty($id)) {
			BetaAmap::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = BetaAmap::getSelection();
		}

		if(BetaAmap::model()
			->select($properties)
			->whereId($id)
			->get($e) === FALSE) {
				$e->setGhost($id);
		}

		return $e;

	}

	public static function getByIds(mixed $ids, array $properties = [], mixed $sort = NULL, mixed $index = NULL): \Collection {

		if(empty($ids)) {
			return new \Collection();
		}

		if($properties === []) {
			$properties = BetaAmap::getSelection();
		}

		if($sort !== NULL) {
			BetaAmap::model()->sort($sort);
		}

		return BetaAmap::model()
			->select($properties)
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, $index);

	}

	public static function getCache(mixed $key, \Closure $callback): mixed {
		self::$cache[$key] ??= $callback();
		return self::$cache[$key];
	}

	public static function getAffected(): ?int {
		return self::$affected;
	}

	public static function getNewElement(array $properties = []): BetaAmap {

		return new BetaAmap($properties);

	}

	public static function create(BetaAmap $e): void {

		BetaAmap::model()->insert($e);

	}

	public static function update(BetaAmap $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = BetaAmap::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, BetaAmap $e, array $properties): void {

		self::$affected = BetaAmap::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(BetaAmap $e): void {

		$e->expects(['id']);

		self::$affected = BetaAmap::model()->delete($e);

	}

}


class BetaAmapPage extends \ModulePage {

	protected string $module = 'structure\BetaAmap';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? BetaAmapLib::getPropertiesCreate(),
		   $propertiesUpdate ?? BetaAmapLib::getPropertiesUpdate()
		);
	}

}
?>