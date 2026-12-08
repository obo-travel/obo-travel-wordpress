/* obo-travel 0.1.0: editor side of the three dynamic blocks. Plain JavaScript, no build step.
 * The preview is rendered by the server, so the editor shows exactly what visitors get. */
(function (wp) {
  "use strict";
  if (!wp || !wp.blocks || !wp.element || !wp.blockEditor || !wp.components || !wp.serverSideRender) return;

  var el = wp.element.createElement;
  var useState = wp.element.useState;
  var useEffect = wp.element.useEffect;
  var __ = wp.i18n && wp.i18n.__ ? wp.i18n.__ : function (s) { return s; };
  var be = wp.blockEditor;
  var C = wp.components;
  var ServerSideRender = wp.serverSideRender;

  // A text field that sets its attribute only when the field loses focus or Enter is
  // pressed, so the server preview is not asked for every key press.
  function LazyText(props) {
    var state = useState(props.value || "");
    var draft = state[0];
    var setDraft = state[1];
    useEffect(function () { setDraft(props.value || ""); }, [props.value]);
    function commit() {
      if (draft !== (props.value || "")) props.onChange(draft.trim());
    }
    return el("div", {
      onBlur: commit,
      onKeyDown: function (e) { if (e.key === "Enter") commit(); }
    }, el(C.TextControl, {
      label: props.label,
      help: props.help,
      value: draft,
      onChange: setDraft,
      __nextHasNoMarginBottom: true,
      __next40pxDefaultSize: true
    }));
  }

  function options(values, texts) {
    return values.map(function (v, i) { return { value: v, label: texts ? texts[i] : v }; });
  }

  function editFor(fields) {
    return function Edit(props) {
      var a = props.attributes;
      var controls = fields.map(function (f) {
        var common = {
          key: f.name,
          label: f.label,
          help: f.help,
          value: a[f.name] || "",
          onChange: function (v) {
            var next = {};
            next[f.name] = v;
            props.setAttributes(next);
          }
        };
        if (f.options) {
          common.options = f.options;
          common.__nextHasNoMarginBottom = true;
          common.__next40pxDefaultSize = true;
          return el(C.SelectControl, common);
        }
        return el(LazyText, common);
      });
      return el("div", be.useBlockProps(),
        el(be.InspectorControls, null,
          el(C.PanelBody, { title: __("Settings", "obo-travel") }, controls)),
        el(ServerSideRender, { block: props.name, attributes: a }));
    };
  }

  function save() { return null; }

  var destination = { name: "destination", label: __("Destination", "obo-travel"), help: __("2 to 80 characters.", "obo-travel") };
  var currency = { name: "currency", label: __("Currency", "obo-travel"), help: __("Optional three letter code such as EUR.", "obo-travel") };

  wp.blocks.registerBlockType("obo-travel/hotel-search", {
    edit: editFor([destination, currency]),
    save: save
  });

  wp.blocks.registerBlockType("obo-travel/budget-planner", {
    edit: editFor([
      { name: "budget", label: __("Total budget", "obo-travel"), help: __("100 to 100000, optional.", "obo-travel") },
      { name: "nights", label: __("Nights", "obo-travel"), options: options(["2", "3", "4", "5", "7"]) },
      { name: "stars", label: __("Stars", "obo-travel"), options: options(["0", "3", "4", "5"], [__("Any", "obo-travel"), __("3 and up", "obo-travel"), __("4 and up", "obo-travel"), "5"]) }
    ]),
    save: save
  });

  wp.blocks.registerBlockType("obo-travel/cheapest-weekends", {
    edit: editFor([
      destination,
      { name: "weeks", label: __("Weeks ahead", "obo-travel"), help: __("1 to 26.", "obo-travel") },
      currency
    ]),
    save: save
  });
})(window.wp);
