(function () {
  const root = document.getElementById("menu-tree-root");
  if (!root) return;
  const menuId = root.dataset.menuId;
  let dragEl = null;
  let saveTimer = null;

  function allItems() {
    return [...root.querySelectorAll(".menu-tree__item")];
  }

  function nestLevel(el) {
    let n = 0;
    let p = el.parentElement;
    while (p && p !== root) {
      if (p.classList && p.classList.contains("menu-tree__children")) n++;
      p = p.parentElement;
    }
    return n;
  }

  function setIndent(el, level) {
    el.style.paddingLeft = Math.max(0, level) * 20 + 12 + "px";
  }

  function buildTreeFromDom(container) {
    const out = [];
    [...container.children].forEach((child) => {
      if (!child.classList || !child.classList.contains("menu-tree__item")) return;
      const id = parseInt(child.dataset.id, 10);
      if (!id) return;
      const node = { id };
      const ul = child.querySelector(":scope > ul.menu-tree__children");
      if (ul) {
        node.children = buildTreeFromDom(ul);
      }
      out.push(node);
    });
    return out;
  }

  function scheduleSave() {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(() => {
      const tree = buildTreeFromDom(root);
      fetch("menus_api.php?action=save_tree&menu_id=" + menuId, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "same-origin",
        body: JSON.stringify({ tree }),
      });
    }, 400);
  }

  function ensureChildrenUl(li) {
    let ul = li.querySelector(":scope > ul.menu-tree__children");
    if (ul) return ul;
    ul = document.createElement("ul");
    ul.className = "menu-tree__children";
    li.appendChild(ul);
    return ul;
  }

  allItems().forEach((item) => {
    item.addEventListener("dragstart", (e) => {
      dragEl = item;
      item.classList.add("dragging");
      e.dataTransfer.effectAllowed = "move";
    });
    item.addEventListener("dragend", () => {
      item.classList.remove("dragging");
      allItems().forEach((x) => x.classList.remove("drop-target"));
      dragEl = null;
      scheduleSave();
    });
    item.addEventListener("dragover", (e) => {
      e.preventDefault();
      if (!dragEl || dragEl === item) return;
      item.classList.add("drop-target");
      const rect = item.getBoundingClientRect();
      const nest = e.clientX > rect.left + 80;
      const parentList = item.parentElement;
      if (nest) {
        const ul = ensureChildrenUl(item);
        ul.appendChild(dragEl);
        setIndent(dragEl, nestLevel(dragEl));
      } else {
        const list = item.parentElement;
        if (list) {
          list.insertBefore(dragEl, item.nextElementSibling);
          setIndent(dragEl, nestLevel(dragEl));
        }
      }
    });
    item.addEventListener("dragleave", () => item.classList.remove("drop-target"));
  });
})();
