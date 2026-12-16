<?php
namespace invoicing;

abstract class LineShareElement extends \Element {

	use \FilterElement;

	private static ?LineShareModel $model = NULL;

	public static function getSelection(): array {
		return LineShare::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): LineShareModel {
		if(self::$model === NULL) {
			self::$model = new LineShareModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('LineShare::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class LineShareModel extends \ModuleModel {

	protected string $module = 'invoicing\LineShare';
	protected string $package = 'invoicing';
	protected string $table = 'invoicingLineShare';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'line' => ['element32', 'invoicing\Line', 'cast' => 'element'],
			'lineAsset' => ['element32', 'invoicing\Line', 'cast' => 'element'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'cast' => 'float'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'line', 'lineAsset', 'amount'
		]);

		$this->propertiesToModule += [
			'line' => 'invoicing\Line',
			'lineAsset' => 'invoicing\Line',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['lineAsset']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['line', 'lineAsset']
		]);

	}

	public function select(...$fields): LineShareModel {
		return parent::select(...$fields);
	}

	public function where(...$data): LineShareModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): LineShareModel {
		return $this->where('id', ...$data);
	}

	public function whereLine(...$data): LineShareModel {
		return $this->where('line', ...$data);
	}

	public function whereLineAsset(...$data): LineShareModel {
		return $this->where('lineAsset', ...$data);
	}

	public function whereAmount(...$data): LineShareModel {
		return $this->where('amount', ...$data);
	}


}


abstract class LineShareCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): LineShare {

		$e = new LineShare();

		if(empty($id)) {
			LineShare::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = LineShare::getSelection();
		}

		if(LineShare::model()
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
			$properties = LineShare::getSelection();
		}

		if($sort !== NULL) {
			LineShare::model()->sort($sort);
		}

		return LineShare::model()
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

	public static function getNewElement(array $properties = []): LineShare {

		return new LineShare($properties);

	}

	public static function create(LineShare $e): void {

		LineShare::model()->insert($e);

	}

	public static function update(LineShare $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = LineShare::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, LineShare $e, array $properties): void {

		self::$affected = LineShare::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(LineShare $e): void {

		$e->expects(['id']);

		self::$affected = LineShare::model()->delete($e);

	}

}


class LineSharePage extends \ModulePage {

	protected string $module = 'invoicing\LineShare';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? LineShareLib::getPropertiesCreate(),
		   $propertiesUpdate ?? LineShareLib::getPropertiesUpdate()
		);
	}

}
?>