/* global acf, jQuery */

// Loaded by the form transport on first selection. Outside a projected form
// the repeater prototype, its collapse preferences and its clone are unchanged.
export function mountRows(form, data, fetchRow) {
  for (const node of form.querySelectorAll("[data-cloakwp-rows]")) {
    const plan = JSON.parse(node.dataset.cloakwpRows);
    const field = acf.getField(jQuery(node));
    setup(field, plan, data, (id) => fetchRow(node.dataset.key, id));
    delete node.dataset.cloakwpRows;
  }
}

function inputPath(keys) {
  return keys.map((key) => "[" + key + "]").join("");
}

// Keep untouched inputs in the row itself so native sorting, deletion and
// serialization work even while a request is pending. Links have three inputs.
function preserve(cell, name, value) {
  if (value && typeof value === "object") {
    for (const key of ["title", "url", "target"])
      preserve(cell, name + "[" + key + "]", value[key]);
    return;
  }
  const input = document.createElement("input");
  input.type = "hidden";
  input.name = name;
  input.value = value ?? "";
  cell.append(input);
}

function setup(field, { paths, labels }, data, fetchRow) {
  const node = field.$el[0];
  const prefix = node.querySelector(".acf-repeater-hidden-input").name;
  const pending = new WeakMap();
  const clone = field.$clone()[0];

  function summarize(row) {
    const cell = row.querySelector(":scope > .acf-fields");
    let button = cell.querySelector(":scope > .cloakwp-row-label");
    if (!button) {
      button = document.createElement("button");
      button.type = "button";
      button.className = "cloakwp-row-label -collapsed-target";
      cell.prepend(button);
    }
    const inputs = [...cell.querySelectorAll("[name]")];
    const values = labels.map((name) => {
      const suffix = inputPath(paths[name]);
      const input = inputs.find(
        (el) => !el.disabled && el.name.endsWith(suffix),
      );
      return input?.selectedOptions?.[0]?.text || input?.value;
    });
    button.textContent =
      values.find(Boolean) || acf.__("Row") + " " + (row.sectionRowIndex + 1);
    button.setAttribute("aria-expanded", "false");
  }

  field.$rows().each((index, row) => {
    const cell = row.querySelector(":scope > .acf-fields");
    for (const [name, path] of Object.entries(paths)) {
      const key = node.dataset.name + "_" + index + "_" + name;
      if (Object.hasOwn(data, key))
        preserve(
          cell,
          prefix + inputPath([row.dataset.id, ...path]),
          data[key],
        );
    }
    row.classList.add("-collapsed");
    row.dataset.cloakwpDeferredRow = "1";
    summarize(row);
  });
  clone.dataset.cloakwpDeferredRow = "1";

  node.addEventListener("click", (event) => {
    const button = event.target.closest(".cloakwp-row-label");
    if (button?.closest(".acf-field-repeater") !== node) return;
    const row = button.closest(".acf-row");
    row
      .querySelector('[data-event="collapse-row"]')
      ?.focus({ preventScroll: true });
    field.expand(jQuery(row));
  });

  async function hydrate(row) {
    row.setAttribute("aria-busy", "true");
    try {
      const source = await fetchRow(row.dataset.id);
      if (!node.contains(row)) return false;
      const controls = source?.querySelector(":scope > .acf-fields");
      if (
        source?.dataset.id !== row.dataset.id ||
        !controls?.querySelector(".acf-field")
      )
        throw new Error("Missing row controls");
      const original = row.querySelector(":scope > .acf-fields");
      original.replaceWith(controls);
      try {
        if (row === clone) acf.disable(jQuery(controls), field.cid);
        else acf.doAction("append", jQuery(controls));
      } catch (error) {
        controls.replaceWith(original);
        throw error;
      }
      delete row.dataset.cloakwpDeferredRow;
      return true;
    } catch {
      field.showNotice({
        text: acf.__("Could not load fields. Please try again."),
        type: "error",
      });
      return false;
    } finally {
      row.removeAttribute("aria-busy");
      pending.delete(row);
    }
  }

  // Keep ACF's own add/duplicate/expand gestures and validation. Once mounted
  // a row stays live, including any edits made since its first expansion.
  const { add, duplicateRow, collapse, expand } = field;
  function whenReady(rows, action) {
    const deferred = rows.filter((row) => row.dataset.cloakwpDeferredRow);
    if (!deferred.length) return action();
    if (deferred.every((row) => pending.has(row))) return false;
    const requests = deferred.map((row) => {
      if (!pending.has(row)) pending.set(row, hydrate(row));
      return pending.get(row);
    });
    Promise.all(requests).then((ready) => {
      if (ready.every(Boolean)) action();
      else {
        // Shift-click can load several rows. Keep successful siblings
        // reachable even when another row needs a retry.
        for (const row of deferred) {
          if (node.contains(row) && row.classList.contains("-collapsed"))
            summarize(row);
        }
      }
    });
    return false;
  }
  field.add = (args) =>
    whenReady([clone], () => {
      if (!args?.before || node.contains(args.before[0]))
        return add.call(field, args);
    });
  field.duplicateRow = ($row) =>
    whenReady([$row[0]], () => {
      if (!node.contains($row[0])) return false;
      const copy = duplicateRow.call(field, $row);
      if (field.isCollapsed($row)) {
        summarize($row[0]);
        if (copy) field.expand(copy);
      }
      return copy;
    });
  field.collapse = ($rows) => {
    $rows.each((_, row) => summarize(row));
    return collapse.call(field, $rows);
  };
  field.expand = ($rows) =>
    whenReady($rows.toArray(), () => {
      $rows.find(".cloakwp-row-label").remove();
      return expand.call(field, $rows);
    });
}
