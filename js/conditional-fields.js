/* global acf */
(() => {
  if (!/^6\.8\./.test(acf.get("acf_version"))) return;
  useGridSwitches();

  // ACF 6.8 constructs a Select2 instance for each post picker before it
  // evaluates conditions. Keep the native select until the picker is shown.
  const picker = acf.getFieldType?.("post_object")?.prototype;
  if (!picker?.initialize) return;

  const waiting = new WeakSet();
  const initialize = picker.initialize;
  function activate(field) {
    if (!waiting.has(field) || field.$el.hasClass("acf-hidden")) return;
    waiting.delete(field);
    initialize.call(field);
  }

  picker.initialize = function (...args) {
    const node = this.$el[0];
    if (!node.dataset.conditions || !node.closest("[data-cloakwp-form]")) {
      return initialize.apply(this, args);
    }
    waiting.add(this);
    // Conditions run synchronously during ACF's append cycle.
    queueMicrotask(() => activate(this));
  };
  acf.addAction("show_field", activate);

  // ACF 6.8 measures and resizes the labels of each switch in turn, forcing
  // layout repeatedly. Its grid already gives both labels equal width.
  function useGridSwitches() {
    const toggle = acf.getFieldType?.("true_false")?.prototype;
    if (toggle?.render) {
      const grids = new WeakMap();
      const render = toggle.render;
      toggle.render = function (...args) {
        const form = this.$el[0]?.closest(".acf-block-fields");
        if (form && form.closest("[data-cloakwp-form]")) {
          if (!grids.has(form)) {
            const control = form.querySelector(".acf-switch");
            grids.set(
              form,
              control && getComputedStyle(control).display === "grid",
            );
          }
          if (grids.get(form)) return;
        }
        return render.apply(this, args);
      };
    }
  }
})();
