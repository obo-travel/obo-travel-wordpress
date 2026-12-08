/* obo-travel 0.1.0: joins the ticked vibes of a budget box into one "vibes" field on submit. */
(function () {
  "use strict";
  var ALLOWED = ["beach", "ski", "party", "spa", "adults_only"];
  document.addEventListener("submit", function (e) {
    var form = e.target;
    if (!form || !form.matches || !form.matches("form[data-obo-travel-planner]")) return;
    var picked = [];
    form.querySelectorAll("input.obo-travel__vibe:checked").forEach(function (box) {
      if (ALLOWED.indexOf(box.value) >= 0 && picked.indexOf(box.value) < 0) picked.push(box.value);
    });
    var field = form.querySelector("input[name=vibes]");
    if (!picked.length) {
      if (field) field.remove();
      return;
    }
    if (!field) {
      field = document.createElement("input");
      field.type = "hidden";
      field.name = "vibes";
      form.appendChild(field);
    }
    field.value = picked.join(",");
  });
})();
