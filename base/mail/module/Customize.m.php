<?php
namespace mail;

abstract class CustomizeElement extends \Element {

	use \FilterElement;

	private static ?CustomizeModel $model = NULL;

	public static function getSelection(): array {
		return Customize::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CustomizeModel {
		if(self::$model === NULL) {
			self::$model = new CustomizeModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Customize::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CustomizeModel extends \ModuleModel {

	protected string $module = 'mail\Customize';
	protected string $package = 'mail';
	protected string $table = 'mailCustomize';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'shop' => ['element32', 'shop\Shop', 'null' => TRUE, 'cast' => 'element'],
			'type' => ['text8', 'min' => 1, 'max' => 40, 'charset' => 'ascii', 'cast' => 'string'],
			'subject' => ['text8', 'min' => 1, 'max' => 150, 'null' => TRUE, 'cast' => 'string'],
			'template' => ['text24', 'min' => 0, 'max' => NULL, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'shop', 'type', 'subject', 'template'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'shop' => 'shop\Shop',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['structure', 'type', 'shop']
		]);

	}

	public function select(...$fields): CustomizeModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CustomizeModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CustomizeModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): CustomizeModel {
		return $this->where('structure', ...$data);
	}

	public function whereShop(...$data): CustomizeModel {
		return $this->where('shop', ...$data);
	}

	public function whereType(...$data): CustomizeModel {
		return $this->where('type', ...$data);
	}

	public function whereSubject(...$data): CustomizeModel {
		return $this->where('subject', ...$data);
	}

	public function whereTemplate(...$data): CustomizeModel {
		return $this->where('template', ...$data);
	}


}


abstract class CustomizeCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Customize {

		$e = new Customize();

		if(empty($id)) {
			Customize::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Customize::getSelection();
		}

		if(Customize::model()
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
			$properties = Customize::getSelection();
		}

		if($sort !== NULL) {
			Customize::model()->sort($sort);
		}

		return Customize::model()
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

	public static function getNewElement(array $properties = []): Customize {

		return new Customize($properties);

	}

	public static function create(Customize $e): void {

		Customize::model()->insert($e);

	}

	public static function update(Customize $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Customize::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Customize $e, array $properties): void {

		self::$affected = Customize::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Customize $e): void {

		$e->expects(['id']);

		self::$affected = Customize::model()->delete($e);

	}

}


class CustomizePage extends \ModulePage {

	protected string $module = 'mail\Customize';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CustomizeLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CustomizeLib::getPropertiesUpdate()
		);
	}

}
?>