<?php
namespace quotation;

abstract class SubmissionElement extends \Element {

	use \FilterElement;

	private static ?SubmissionModel $model = NULL;

	public static function getSelection(): array {
		return Submission::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SubmissionModel {
		if(self::$model === NULL) {
			self::$model = new SubmissionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Submission::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SubmissionModel extends \ModuleModel {

	protected string $module = 'quotation\Submission';
	protected string $package = 'quotation';
	protected string $table = 'quotationSubmission';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'quotation' => ['element32', 'quotation\Quotation', 'null' => TRUE, 'cast' => 'element'],
			'quotations' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'prices' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'confirmedAt' => ['date', 'cast' => 'string'],
			'confirmedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'quotation', 'quotations', 'prices', 'confirmedAt', 'confirmedBy'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'quotation' => 'quotation\Quotation',
			'confirmedBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure', 'confirmedAt']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['structure', 'quotation', 'confirmedAt']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'quotations' :
				return 0;

			case 'prices' :
				return 0;

			case 'confirmedAt' :
				return new \Sql('CURDATE()');

			case 'confirmedBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): SubmissionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SubmissionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SubmissionModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): SubmissionModel {
		return $this->where('structure', ...$data);
	}

	public function whereQuotation(...$data): SubmissionModel {
		return $this->where('quotation', ...$data);
	}

	public function whereQuotations(...$data): SubmissionModel {
		return $this->where('quotations', ...$data);
	}

	public function wherePrices(...$data): SubmissionModel {
		return $this->where('prices', ...$data);
	}

	public function whereConfirmedAt(...$data): SubmissionModel {
		return $this->where('confirmedAt', ...$data);
	}

	public function whereConfirmedBy(...$data): SubmissionModel {
		return $this->where('confirmedBy', ...$data);
	}


}


abstract class SubmissionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Submission {

		$e = new Submission();

		if(empty($id)) {
			Submission::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Submission::getSelection();
		}

		if(Submission::model()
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
			$properties = Submission::getSelection();
		}

		if($sort !== NULL) {
			Submission::model()->sort($sort);
		}

		return Submission::model()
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

	public static function getNewElement(array $properties = []): Submission {

		return new Submission($properties);

	}

	public static function create(Submission $e): void {

		Submission::model()->insert($e);

	}

	public static function update(Submission $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Submission::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Submission $e, array $properties): void {

		self::$affected = Submission::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Submission $e): void {

		$e->expects(['id']);

		self::$affected = Submission::model()->delete($e);

	}

}


class SubmissionPage extends \ModulePage {

	protected string $module = 'quotation\Submission';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SubmissionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SubmissionLib::getPropertiesUpdate()
		);
	}

}
?>