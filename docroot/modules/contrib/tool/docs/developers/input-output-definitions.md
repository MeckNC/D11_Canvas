# Input and output definitions

A tool describes the data it accepts and returns with typed definitions. These
definitions drive validation, the execute form, config schema, and how the tool is
serialized for an AI function or MCP tool.

## Input definitions

Inputs are declared with `InputDefinition`, a typed-data definition (it extends
core's `DataDefinition`). Its constructor takes:

| Argument | Default | Purpose |
| --- | --- | --- |
| `data_type` | required | The typed data type, for example `string`, `integer`, `boolean`, `email`, `entity`. |
| `label` | required | Human readable label. |
| `description` | required | What the input is for. |
| `required` | `TRUE` | Whether the input must be provided. |
| `default_value` | `NULL` | Default when none is provided. |
| `constraints` | `[]` | Typed Data validation constraints. |
| `locked` | `FALSE` | Whether the value is fixed and not user editable. |
| `nullable` | `FALSE` | Whether null is a value rather than "not given" (see [Null and not given](#null-and-not-given)). |

For structured and list inputs the module provides specialized definitions:

- `MapInputDefinition` for an object with named properties, or keyed by name
  (see [Maps keyed by name](#maps-keyed-by-name)).
- `ListInputDefinition` for a repeated value.
- `EntityInputDefinition` for an entity reference.

When a caller sends a map without an optional property, the tool receives that
property's `default_value`. The same applies inside a nested map, a map that
falls back to its own `default_value`, each map in a list, and each item of a
map keyed by name. A required property is not filled: a caller that sends the
map must send it. A property sent as `null` reads as left out and gets its
`default_value` too, unless the property is nullable.

A map the caller leaves out reads as its own `default_value`. Without one, an
optional map reads as `NULL`, and a required map is built from its properties'
defaults.

A list is declared with `ListInputDefinition`: its own constraints, such as
`Count`, bind the list, and its item definition carries the constraints of each
item. The definition classes have no `multiple` flag
([#3583050](https://git.drupalcode.org/project/tool/-/work_items/3583050)): a
repeated value is a list.

### Maps keyed by name

Some objects are keyed by name rather than by properties declared in advance:
`target_bundles` maps each bundle ID to itself, and an image style's `effects`
are keyed by effect UUID. Declare such a map with an `item_definition` that
describes every value:

```php
'target_bundles' => new MapInputDefinition(
  label: new TranslatableMarkup('Target bundles'),
  description: new TranslatableMarkup('The bundles to reference, keyed by bundle ID.'),
  item_definition: new InputDefinition(
    data_type: 'string',
    label: new TranslatableMarkup('Bundle'),
    description: new TranslatableMarkup('A bundle ID.'),
  ),
),
```

The map is advertised as an object whose `additionalProperties` is the item's
schema. Each value is validated and transformed against the item definition, an
object sent to the map is not wrapped into a list, and an empty map is sent as
`{}`. A map may declare properties as well: a declared key uses its own
definition and every other key the item definition. Without an item definition,
a key the map does not declare is neither advertised nor validated.
`MapOutputDefinition` takes the same `item_definition` argument.

`InputDefinition::fromConfigSchema()` derives a config schema `sequence` as a
list unless it is keyed by name. A sequence with `orderby: key` is keyed. Config
schema marks no other keyed sequence, so name those in the second argument as
property paths, with dots between names and `*` for the items of a sequence:

```php
$settings = InputDefinition::fromConfigSchema(
  ['type' => 'entity_reference_selection.default'],
  ['target_bundles'],
);
```

### Required, empty, and NotBlank

`required` means the value is present and not NULL. It says nothing about
size: an empty list (`[]`) and an empty map (`{}`) are values, and a required
list or map input accepts them, matching the JSON Schema the tool advertises,
where `required` only names the keys a caller must send. The same rule holds
for outputs: a required map output may return `{}`, and "zero results" is
still a result.

When an input must not be empty, declare that:

- `NotBlank` for "must not be empty", on a string, list, or map. It is
  advertised as `minLength: 1`, `minItems: 1`, or `minProperties: 1`.
- `Count` for exact bounds on a list's items or a map's properties,
  advertised as `minItems`/`maxItems` or `minProperties`/`maxProperties`.

```php
'nodes' => new ListInputDefinition(
  label: new TranslatableMarkup('Nodes'),
  description: new TranslatableMarkup('The nodes to export.'),
  constraints: ['NotBlank' => []],
  item_definition: new EntityInputDefinition('entity:node', ...),
),
```

Think about the empty value especially where it would replace stored data: a
tool that writes the settings a caller sends should either declare `NotBlank`
or treat an empty value as "nothing to do", so a caller's `{}` cannot wipe a
configuration by accident. An item definition's constraints bind each item
and imply nothing for the list itself: to require a non-empty list, declare
`NotBlank` or `Count` on the list
([#3583069](https://git.drupalcode.org/project/tool/-/work_items/3583069)).

### Null and not given

`nullable` says whether null is a value the input accepts. It defaults to
`FALSE`, so null means "not given": an input sent as `null` reads as its
`default_value`, and a required one without a default is missing. Declare
`nullable: TRUE` when the tool must tell the two apart, for example "clear the
summary" from "leave it unchanged":

```php
'summary' => new InputDefinition(
  data_type: 'string',
  label: new TranslatableMarkup('Summary'),
  description: new TranslatableMarkup('The new summary, or null to clear it.'),
  required: FALSE,
  nullable: TRUE,
),
```

Left out, `summary` reads as its default; sent as `null`, the tool receives
`NULL`. `required: TRUE, nullable: TRUE` must be sent, and may be `null`: it
stays in the schema's `required` keys and its type gains `null`. An optional
input that must not be null declares `NotNull`, which removes the null branch
from the schema. On a nullable input `NotNull`, or `NotBlank` without
`allowNull`, turns the flag off: null reads as "not given" again.

The same rule applies inside a map: a null in an optional property reads as
left out, so it gets the property's `default_value`, unless the property is
nullable. A null item in a list is refused unless the item definition is
nullable.

### Example values

An input definition can carry illustrative example values, emitted as the JSON
Schema `examples` keyword next to `default` when the definition is serialized.
Examples help a non-deterministic caller (an LLM function call, an MCP client)
produce well-formed values for inputs whose shape is not obvious from the type
and description alone. Declare them in the `#[Tool]` attribute:

```php
'field_name' => new InputDefinition(
  data_type: 'string',
  label: new TranslatableMarkup('Field name'),
  description: new TranslatableMarkup('The machine name of the field.'),
  examples: ['field_tags', 'field_summary'],
),
```

`setExamples()` sets them on an already built definition. Examples always
describe a single value: a list input declares them on its item definition, they
are emitted on the item schema (`items.examples`) and the array level stays
clean.

Examples are annotations, not validation constraints: they are emitted verbatim
and never validated or stripped at runtime. They are authored against the
definition as declared — an event subscriber or refiner that re-types an input
in place is responsible for updating or clearing its examples, the same
contract that applies to `default_value`. A subscriber that swaps in a whole
replacement definition sheds them automatically.

### Media types

A string input or output can say what it contains with the `MediaType`
constraint. The definition is serialized with the JSON Schema
`contentMediaType` keyword, so a caller can tell a summary that carries HTML
from a title that is plain text:

```php
'summary' => new InputDefinition(
  data_type: 'string',
  label: new TranslatableMarkup('Summary'),
  description: new TranslatableMarkup('The summary, as HTML.'),
  constraints: ['MediaType' => ['type' => 'text/html']],
),
```

Like examples, `MediaType` is an annotation: it accepts every value and
checks nothing. It describes the string's own content, not the resource a URI
points to, and only string schemas get the keyword. `text/html` says a string
carries markup, not that the markup is safe or was filtered. An input marked
`text/html` arrives exactly as the caller sent it, and an output carries
whatever your tool returned. Filter it before you render it, through a text
format or `Xss::filterAdmin()`.

## Output definitions

Outputs are declared with `OutputDefinition`. It mirrors `InputDefinition`: the
constructor takes the same arguments in the same order, minus `locked`, and
`description` is required. A repeated output is a `ListOutputDefinition`. An
output can carry a [media type](#media-types) too; `text/html` on an output is still not
safe to render unfiltered.

`required` on an output is key presence: the tool must set it. `nullable`
says whether null is a value the output carries. It defaults to `FALSE`, so
null means absence: an optional output set to `NULL` is left out of the
result and reads back as its default, and a required one set to `NULL` is
missing. An output that is always sent but holds null when there is no value,
such as a photo's EXIF date or a timestamp that has not happened yet, declares
`required: TRUE, nullable: TRUE`: it is listed in the parent's `required`
keys and its type gains `null`. `required: FALSE, nullable: TRUE` may be
missing or null. The same rule applies inside a map: a null in an optional
property is left out of the sent value unless the property is nullable. A
list item cannot be left out without moving the items after it, so a null
item is a violation unless the item definition is nullable. Inputs take the
same flag (see [Null and not given](#null-and-not-given)).

A `datetime_iso8601` output says what it holds with a marker constraint:
`DateTime` is advertised as `date-time` and `DateOnly` as `date`. Without a
marker it is advertised as either, the same as an unmarked input. A value in
the UTC storage format, such as `2026-08-01T12:35:07`, is sent as RFC 3339
(`2026-08-01T12:35:07+00:00`) unless the output is `DateOnly`. A bare date, or
a value that already carries an offset, is sent as the tool returned it.

An output is declared with an `*OutputDefinition` class. A core
`ContextDefinition` or `EntityContextDefinition`, or an input definition class,
declared as an output fails by parameter type
([#3583050](https://git.drupalcode.org/project/tool/-/work_items/3583050)).

For structured and list outputs the module provides matching definitions:

- `MapOutputDefinition` for an object with named properties, or keyed by name.
  Every property, and the item definition, must be an
  `OutputDefinitionInterface`.
- `ListOutputDefinition` for a repeated value.
- `EntityOutputDefinition` for an entity reference.

Each output your tool returns from `doExecute()` must have a matching definition,
keyed by the same name. The runtime sets only the output values that correspond to
a declared definition; extra values in the result are not exposed as outputs, and
output transforms are not applied to them.

## The type system: adapters

Each data type is mapped to a **typed data adapter**, a plugin under
`Plugin/tool/TypedData/Adapter/`. An adapter knows how to render a form element for
the type, how to read a submitted value back, and how to build a config schema
definition for it. The module ships adapters for:

| Adapter | Types it handles |
| --- | --- |
| `StringAdapter` | Strings. |
| `TextAdapter` | Long text. |
| `NumberAdapter` | Integers and floats. |
| `BooleanAdapter` | Booleans. |
| `EmailAdapter` | Email addresses. |
| `SelectAdapter` | A value from a fixed set of options. |
| `ListAdapter` | Lists of values. |
| `MapAdapter` | Structured maps. |
| `EntityAdapter` | Entity references. |
| `UndefinedAdapter` | Fallback for types without a specific adapter. |

To support a new data type, add an adapter plugin with the `#[TypedDataAdapter]`
attribute. The `plugin.manager.tool.typed_data_adapter` manager resolves the adapter
for a given data definition.

### The widget contract

An adapter works on plain values. `buildElement($definition, $value)` returns the
form element for a definition holding a value, and `extractValue($definition,
$element, $submitted)` reads the value back out of what Form API submitted for
that element. No typed data object and no subform state is threaded through a
widget:

- The element an adapter returns **is** the input, or the container of a
  composite value: a string is a textfield, a map with declared properties is a
  fieldset whose children are keyed by property name, a list is a fieldset whose
  rows are keyed by delta. Nothing is nested under a `value` key, so the submitted
  tree already has the shape of the value.
- A host places the element where it likes and reads the submission at the
  element's own `#parents`, which Form API assigns once the form is processed and
  which are absolute in the complete form. The plugin forms do this through the
  complete form state even when a host hands them a `SubformState`, so a plugin
  form embedded under a container of the host's works the same as one at the
  root.
- An adapter turns its element's own spelling of "nothing" into `NULL` (an empty
  textfield, the empty option of a select, an empty row of a list) and nothing
  more. Casts between types, such as a numeric string to an integer, are the
  host's, done once where it hands the values to the tool.
- `errorElement($element, $violation)` names the element a violation on the
  value is reported against; the element itself unless the adapter has a better
  place, such as the autocomplete inside the entity adapter's fieldset.

Two behaviors follow from the definition alone. A select drawn for a `Choice` or
`PluginExists` constraint applies the empty option rule: an optional select
offers "- None -", a required one offers "- Select -" until it holds a valid
choice, and a value the options do not include is never put back into the list.
A `Length` constraint sets `#maxlength` on text inputs and a `Range` constraint
sets `#min` and `#max` on number inputs.

The previous methods, `formElement()`, `extractFormValues()` and
`validateElement()`, which took typed data and a subform state and nested the
element under `value`, are removed. A custom adapter must implement
`buildElement()`.

### Which data definition to pass

An input or output definition is a data definition in its own right, but it
reports only what the tool author declared. An adapter and
`TypedDataManager::create()` need the *effective* definition — the one a value
is actually stored and validated against, rebuilt from the typed data registry
with the author's constraints merged in. Build it with
`EffectiveDataDefinition::createFrom()`, which returns a fresh core definition
and never modifies the declared one:

```php
$definition = $this->plugin->getInputDefinitions()['nodes'];
$effective = EffectiveDataDefinition::createFrom($definition);

$adapter_manager = \Drupal::service('plugin.manager.tool.typed_data_adapter');
$adapter_definition = $adapter_manager->getDefinitionFromDataDefinition($effective);
$adapter = $adapter_manager->createInstance($adapter_definition['id']);

$element = $adapter->buildElement($effective, $value);
```

Adapters match on data type, so the declared and effective definitions resolve
to the same adapter. The effective definition matters for what the adapter and
the typed data read from it: a plain `'map'`- or `'list'`-typed
`InputDefinition` is not a `MapDataDefinition` or `ListDataDefinition`, and the
declared definition carries none of the typed-data defaults (`PrimitiveType`,
`NotNull`, entity type and bundle) that validation of the widget's value relies
on.

Use the effective definition to build the widget and the typed data object. To
validate an input value, call `$tool->validateInputValue($definition, $value)`
with the declared definition. Calling `validate()` on the typed data skips list
items and the required check on lists and maps, and it runs entity field
validation that tool inputs don't apply.

`EffectiveDataDefinition::createFrom()` replaces the `getDataDefinition()` method
removed from the input and output definition interfaces in
[#3583019](https://git.drupalcode.org/project/tool/-/work_items/3583019). The
module's own `ConfigureToolPluginForm` and `ExecuteToolPluginForm` use it exactly
this way.

## Config schema

Adapters also produce the config schema for a tool's inputs. The
[Tool Explorer](../usage/tool-explorer.md) view page uses this to generate a
suggested `tool.plugin.<id>` schema when one is missing. The suggested root mapping
carries the `FullyValidatable` constraint, so once you add the schema Drupal
validates stored input values against their constraints.

## Refining inputs dynamically

A tool can adjust its input definitions based on the values of other inputs. To do
this, pass `input_definition_refiners` to the `#[Tool]` attribute and implement
`InputDefinitionRefinerInterface`. Its `refineInputDefinition($name, $definition, $values)`
method receives the input being refined and the current values, and returns the
refined definition. The attribute enforces the interface: declaring refiners on a
class that does not implement it throws at definition build time.

To replace the definition of a list input, return a `ListInputDefinition`.

A refiner must preserve or narrow the item data type of a list or keyed map.
Changing string items to integer items throws a `LogicException`, since the
advertised item schema still describes strings.
