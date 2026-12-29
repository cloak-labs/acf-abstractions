const assert = require("node:assert/strict");
const { readFileSync } = require("node:fs");
const { test } = require("node:test");
const vm = require("node:vm");

function editor(version = "6.8.10") {
  const hooks = new Map();
  const picker = {
    initialize() {
      this.calls++;
    },
  };
  const toggle = {
    render() {
      return "measured";
    },
  };
  const acf = {
    get: () => version,
    getFieldType: (type) => ({
      prototype: type === "post_object" ? picker : toggle,
    }),
    addAction: (name, fn) => hooks.set(name, fn),
  };
  const source = readFileSync(
    require.resolve("../../js/conditional-fields.js"),
    "utf8",
  );
  vm.runInNewContext(source, {
    acf,
    queueMicrotask,
    getComputedStyle: (el) => el,
  });
  return { picker, toggle, hooks };
}

function postPicker(scoped = true) {
  const field = { calls: 0, hidden: true };
  field.$el = {
    0: { dataset: { conditions: "1" }, closest: () => scoped },
    hasClass: () => field.hidden,
  };
  return field;
}

test("only hidden pickers wait for ACF to show them, and initialize once", async () => {
  const { picker, hooks } = editor();
  const field = postPicker();
  const active = postPicker();
  active.hidden = false;
  picker.initialize.call(field);
  picker.initialize.call(active);
  await Promise.resolve();
  assert.equal(active.calls, 1);
  assert.equal(field.calls, 0);
  field.hidden = false;
  hooks.get("show_field")(field);
  hooks.get("show_field")(field);
  assert.equal(field.calls, 1);
});

test("unrelated forms and other ACF versions initialize immediately", () => {
  for (const [version, scoped] of [
    ["6.8.10", false],
    ["6.9.0", true],
  ]) {
    const field = postPicker(scoped);
    editor(version).picker.initialize.call(field);
    assert.equal(field.calls, 1);
  }
});

test("skip label measurements only for grid switches in deferred forms", () => {
  const { toggle } = editor();
  function render(display, scoped) {
    const form = { closest: () => scoped, querySelector: () => ({ display }) };
    return toggle.render.call({ $el: [{ closest: () => form }] });
  }
  assert.equal(render("grid", true), undefined);
  assert.equal(render("inline-flex", true), "measured");
  assert.equal(render("grid", false), "measured");
});
