/**
 * Custom accessible glassmorphism filter dropdown controls.
 */

export function closeAllFilterDropdowns(exceptDropdown = null) {
  document.querySelectorAll('[data-filter-dropdown]').forEach(container => {
    if (container === exceptDropdown) return;

    const trigger = container.querySelector('[data-dropdown-trigger]');
    const menu = container.querySelector('[data-dropdown-menu]');
    const chevron = container.querySelector('[data-dropdown-chevron]');

    trigger?.setAttribute('aria-expanded', 'false');
    trigger?.classList.remove('border-[#8B5CF6]', 'ring-2', 'ring-violet-500/25');
    menu?.classList.add('hidden');
    chevron?.classList.remove('rotate-180');
  });
}

export function setDropdownValue(name, value) {
  const container = document.querySelector(`[data-filter-dropdown="${name}"]`);
  if (!container) return;

  const options = [...container.querySelectorAll('[data-dropdown-option]')];
  const matchedOption = options.find(option => option.dataset.value === value) || options[0];
  if (!matchedOption) return;

  const labelEl = container.querySelector('[data-dropdown-label]');
  if (labelEl) {
    labelEl.textContent = matchedOption.querySelector('span')?.textContent?.trim() || matchedOption.textContent.trim();
  }

  options.forEach(option => {
    const isSelected = option === matchedOption;
    option.setAttribute('aria-selected', String(isSelected));
    option.classList.toggle('bg-violet-500/20', isSelected);
    option.classList.toggle('text-violet-200', isSelected);
    option.classList.toggle('font-semibold', isSelected);
    option.classList.toggle('text-slate-300', !isSelected);
    option.classList.toggle('hover:bg-slate-800/90', !isSelected);
    option.classList.toggle('hover:text-white', !isSelected);
    option.querySelector('[data-option-check]')?.classList.toggle('hidden', !isSelected);
  });
}

export function initFilterDropdowns({ onSelect }) {
  document.querySelectorAll('[data-filter-dropdown]').forEach(container => {
    const name = container.dataset.filterDropdown;
    const trigger = container.querySelector('[data-dropdown-trigger]');
    const menu = container.querySelector('[data-dropdown-menu]');
    const chevron = container.querySelector('[data-dropdown-chevron]');
    const options = [...container.querySelectorAll('[data-dropdown-option]')];

    const setOpen = isOpen => {
      if (isOpen) {
        closeAllFilterDropdowns(container);
      }
      trigger.setAttribute('aria-expanded', String(isOpen));
      trigger.classList.toggle('border-[#8B5CF6]', isOpen);
      trigger.classList.toggle('ring-2', isOpen);
      trigger.classList.toggle('ring-violet-500/25', isOpen);
      menu.classList.toggle('hidden', !isOpen);
      chevron.classList.toggle('rotate-180', isOpen);

      if (isOpen) {
        const selected = options.find(opt => opt.getAttribute('aria-selected') === 'true');
        selected?.scrollIntoView({ block: 'nearest' });
      }
    };

    trigger.addEventListener('click', event => {
      event.stopPropagation();
      setOpen(menu.classList.contains('hidden'));
    });

    trigger.addEventListener('keydown', event => {
      if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        setOpen(true);
        const selected = options.find(opt => opt.getAttribute('aria-selected') === 'true') || options[0];
        selected?.focus();
      } else if (event.key === 'Escape') {
        setOpen(false);
      }
    });

    options.forEach((option, index) => {
      option.addEventListener('click', () => {
        const selectedValue = option.dataset.value;
        setOpen(false);
        trigger.focus();
        onSelect(name, selectedValue);
      });

      option.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown') {
          event.preventDefault();
          options[(index + 1) % options.length].focus();
        } else if (event.key === 'ArrowUp') {
          event.preventDefault();
          options[(index - 1 + options.length) % options.length].focus();
        } else if (event.key === 'Escape') {
          event.preventDefault();
          setOpen(false);
          trigger.focus();
        }
      });
    });
  });

  document.addEventListener('click', event => {
    const clickedInsideDropdown = event.target instanceof Element
      && event.target.closest('[data-filter-dropdown]');

    if (!clickedInsideDropdown) {
      closeAllFilterDropdowns();
    }
  });
}
