/**
 * Main Client Application Initialization & Interactive UI Script
 */
document.addEventListener("DOMContentLoaded", () => {
  // 1. Mobile Drawer Toggle
  const mobileToggleBtn = document.getElementById("mobile-toggle-btn");
  const mobileDrawer = document.getElementById("mobile-drawer");

  if (mobileToggleBtn && mobileDrawer) {
    mobileToggleBtn.addEventListener("click", () => {
      mobileDrawer.classList.toggle("open");
    });

    // Close drawer when clicking outside
    document.addEventListener("click", (e) => {
      if (
        !mobileToggleBtn.contains(e.target) &&
        !mobileDrawer.contains(e.target)
      ) {
        mobileDrawer.classList.remove("open");
      }
    });
  }

  // 2. FAQ Accordion Toggle
  const accordionHeaders = document.querySelectorAll(".accordion-header");
  accordionHeaders.forEach((header) => {
    header.addEventListener("click", () => {
      const item = header.parentElement;
      item.classList.toggle("active");
      const icon = header.querySelector(".accordion-icon");
      if (icon) {
        icon.textContent = item.classList.contains("active") ? "−" : "+";
      }
    });
  });

  // 3. Auto-dismiss flash Alert Messages only (keep static .alert-info / .alert-warning boxes)
  const alerts = document.querySelectorAll(
    ".alert-success, .alert-danger, .alert[data-auto-dismiss]",
  );
  alerts.forEach((alert) => {
    setTimeout(() => {
      alert.style.opacity = "0";
      setTimeout(() => alert.remove(), 300);
    }, 5000);
  });
});

// 4. Modern Subject Cards Interaction & Search Filter
function toggleSubjectCard(cardEl) {
  const chk = cardEl.querySelector(".subject-card-checkbox");
  if (chk && !chk.disabled) {
    chk.checked = !chk.checked;
    syncSubjectCardState(cardEl);
    chk.dispatchEvent(new Event("change", { bubbles: true }));
  }
}

function syncSubjectCardState(cardEl) {
  const chk = cardEl.querySelector(".subject-card-checkbox");
  if (chk && chk.checked) {
    cardEl.classList.add("selected");
  } else {
    cardEl.classList.remove("selected");
  }
}

function filterSubjectCards(query, gridId) {
  const grid = document.getElementById(gridId);
  if (!grid) return;
  const cards = grid.querySelectorAll(".subject-card");
  const q = (query || "").trim().toLowerCase();
  let visibleCount = 0;

  cards.forEach((card) => {
    const searchText = (card.getAttribute("data-search") || "").toLowerCase();
    if (!q || searchText.indexOf(q) !== -1) {
      card.style.setProperty("display", "flex", "important");
      visibleCount++;
    } else {
      card.style.setProperty("display", "none", "important");
    }
  });

  let emptyState = document.getElementById(gridId + "_empty");
  if (visibleCount === 0) {
    if (!emptyState) {
      emptyState = document.createElement("div");
      emptyState.id = gridId + "_empty";
      emptyState.className = "empty-subject-state";
      emptyState.style.cssText =
        "grid-column: 1 / -1; text-align: center; padding: 2rem 1rem; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); margin-top: 0.5rem;";
      emptyState.innerHTML = `
                <div style="font-size: 2rem; margin-bottom: 0.5rem;">🔍</div>
                <h4 style="margin: 0; font-size: 1rem; color: var(--text-main); font-weight: 700;">No approved modules match your search.</h4>
                <p class="text-muted" style="margin: 0.25rem 0 0; font-size: 0.85rem;">Try searching for a different module code, subject name, or department.</p>
            `;
      grid.appendChild(emptyState);
    }
    emptyState.style.display = "block";
  } else if (emptyState) {
    emptyState.style.display = "none";
  }
}

function toggleRequestSubjectSection(chkId, fieldsId) {
  const chk = document.getElementById(chkId);
  if (!chk) return;
  chk.checked = !chk.checked;
  syncRequestSubjectSection(chk.checked, fieldsId);
}

function syncRequestSubjectSection(isExpanded, fieldsId) {
  const fields = document.getElementById(fieldsId);
  if (!fields) return;

  const inputs = fields.querySelectorAll("input, textarea, select");

  if (isExpanded) {
    fields.classList.add("expanded");
    inputs.forEach((input) => (input.disabled = false));
    const nameInput = fields.querySelector('input[name="other_subject_name"]');
    if (nameInput) nameInput.required = true;
  } else {
    fields.classList.remove("expanded");
    inputs.forEach((input) => {
      input.disabled = true;
      input.required = false;
    });
  }
}

function cancelRequestSubjectSection(chkId, fieldsId) {
  const chk = document.getElementById(chkId);
  if (chk) chk.checked = false;

  const fields = document.getElementById(fieldsId);
  if (fields) {
    const inputs = fields.querySelectorAll("input, textarea, select");
    inputs.forEach((input) => {
      if (input.type === "checkbox" || input.type === "radio") {
        input.checked = false;
      } else {
        input.value = "";
      }
      input.required = false;
      input.disabled = true;
    });
  }
  syncRequestSubjectSection(false, fieldsId);
}

// Aliases for backward compatibility
const toggleRequestSubjectCard = toggleRequestSubjectSection;
const toggleRequestSubjectCardState = syncRequestSubjectSection;
const cancelRequestSubjectCard = cancelRequestSubjectSection;

document.addEventListener("DOMContentLoaded", function () {
  const searchBindings = [
    { inputId: "subject_search_input", gridId: "register_subject_grid" },
    { inputId: "onboarding_subject_search", gridId: "onboarding_subject_grid" },
  ];

  searchBindings.forEach((item) => {
    const el = document.getElementById(item.inputId);
    if (el) {
      el.addEventListener("input", function () {
        filterSubjectCards(this.value, item.gridId);
      });
      el.addEventListener("keyup", function () {
        filterSubjectCards(this.value, item.gridId);
      });
    }
  });
});
