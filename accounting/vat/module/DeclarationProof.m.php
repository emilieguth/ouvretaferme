<?php
namespace vat;

abstract class DeclarationProofElement extends \Element {

	use \FilterElement;

	private static ?DeclarationProofModel $model = NULL;

	public static function getSelection(): array {
		return DeclarationProof::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DeclarationProofModel {
		if(self::$model === NULL) {
			self::$model = new DeclarationProofModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('DeclarationProof::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DeclarationProofModel extends \ModuleModel {

	protected string $module = 'vat\DeclarationProof';
	protected string $package = 'vat';
	protected string $table = 'vatDeclarationProof';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'declaration' => ['element32', 'vat\Declaration', 'cast' => 'element'],
			'proof' => ['element32', 'proof\Proof', 'cast' => 'element'],
			'thirdPartyName' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'number' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'date' => ['date', 'cast' => 'string'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'vat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'declaration', 'proof', 'thirdPartyName', 'number', 'date', 'amount', 'vat', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'declaration' => 'vat\Declaration',
			'proof' => 'proof\Proof',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['proof']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['declaration', 'proof']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): DeclarationProofModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DeclarationProofModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DeclarationProofModel {
		return $this->where('id', ...$data);
	}

	public function whereDeclaration(...$data): DeclarationProofModel {
		return $this->where('declaration', ...$data);
	}

	public function whereProof(...$data): DeclarationProofModel {
		return $this->where('proof', ...$data);
	}

	public function whereThirdPartyName(...$data): DeclarationProofModel {
		return $this->where('thirdPartyName', ...$data);
	}

	public function whereNumber(...$data): DeclarationProofModel {
		return $this->where('number', ...$data);
	}

	public function whereDate(...$data): DeclarationProofModel {
		return $this->where('date', ...$data);
	}

	public function whereAmount(...$data): DeclarationProofModel {
		return $this->where('amount', ...$data);
	}

	public function whereVat(...$data): DeclarationProofModel {
		return $this->where('vat', ...$data);
	}

	public function whereCreatedAt(...$data): DeclarationProofModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): DeclarationProofModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class DeclarationProofCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): DeclarationProof {

		$e = new DeclarationProof();

		if(empty($id)) {
			DeclarationProof::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = DeclarationProof::getSelection();
		}

		if(DeclarationProof::model()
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
			$properties = DeclarationProof::getSelection();
		}

		if($sort !== NULL) {
			DeclarationProof::model()->sort($sort);
		}

		return DeclarationProof::model()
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

	public static function getNewElement(array $properties = []): DeclarationProof {

		return new DeclarationProof($properties);

	}

	public static function create(DeclarationProof $e): void {

		DeclarationProof::model()->insert($e);

	}

	public static function update(DeclarationProof $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = DeclarationProof::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, DeclarationProof $e, array $properties): void {

		self::$affected = DeclarationProof::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(DeclarationProof $e): void {

		$e->expects(['id']);

		self::$affected = DeclarationProof::model()->delete($e);

	}

}


class DeclarationProofPage extends \ModulePage {

	protected string $module = 'vat\DeclarationProof';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DeclarationProofLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DeclarationProofLib::getPropertiesUpdate()
		);
	}

}
?>
