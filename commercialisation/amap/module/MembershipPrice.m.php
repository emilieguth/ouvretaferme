<?php
namespace amap;

abstract class MembershipPriceElement extends \Element {

	use \FilterElement;

	private static ?MembershipPriceModel $model = NULL;

	public static function getSelection(): array {
		return MembershipPrice::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): MembershipPriceModel {
		if(self::$model === NULL) {
			self::$model = new MembershipPriceModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('MembershipPrice::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class MembershipPriceModel extends \ModuleModel {

	protected string $module = 'amap\MembershipPrice';
	protected string $package = 'amap';
	protected string $table = 'amapMembershipPrice';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'amap' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'name' => ['text8', 'min' => 1, 'max' => 50, 'collate' => 'general', 'cast' => 'string'],
			'amount' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.0, 'max' => 999999.99, 'cast' => 'float'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'amap', 'name', 'amount'
		]);

		$this->propertiesToModule += [
			'amap' => 'structure\Structure',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['amap']
		]);

	}

	public function select(...$fields): MembershipPriceModel {
		return parent::select(...$fields);
	}

	public function where(...$data): MembershipPriceModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): MembershipPriceModel {
		return $this->where('id', ...$data);
	}

	public function whereAmap(...$data): MembershipPriceModel {
		return $this->where('amap', ...$data);
	}

	public function whereName(...$data): MembershipPriceModel {
		return $this->where('name', ...$data);
	}

	public function whereAmount(...$data): MembershipPriceModel {
		return $this->where('amount', ...$data);
	}


}


abstract class MembershipPriceCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): MembershipPrice {

		$e = new MembershipPrice();

		if(empty($id)) {
			MembershipPrice::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = MembershipPrice::getSelection();
		}

		if(MembershipPrice::model()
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
			$properties = MembershipPrice::getSelection();
		}

		if($sort !== NULL) {
			MembershipPrice::model()->sort($sort);
		}

		return MembershipPrice::model()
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

	public static function getNewElement(array $properties = []): MembershipPrice {

		return new MembershipPrice($properties);

	}

	public static function create(MembershipPrice $e): void {

		MembershipPrice::model()->insert($e);

	}

	public static function update(MembershipPrice $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = MembershipPrice::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, MembershipPrice $e, array $properties): void {

		self::$affected = MembershipPrice::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(MembershipPrice $e): void {

		$e->expects(['id']);

		self::$affected = MembershipPrice::model()->delete($e);

	}

}


class MembershipPricePage extends \ModulePage {

	protected string $module = 'amap\MembershipPrice';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? MembershipPriceLib::getPropertiesCreate(),
		   $propertiesUpdate ?? MembershipPriceLib::getPropertiesUpdate()
		);
	}

}
?>