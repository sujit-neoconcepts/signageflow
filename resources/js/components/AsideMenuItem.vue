<script setup>
import { Link } from "@inertiajs/vue3";
import { ref, computed, watch } from "vue";
//import { RouterLink } from "vue-router";
import { useStyleStore } from "@/stores/style.js";
import { mdiChevronDown, mdiChevronRight } from "@mdi/js";
import { getButtonColor } from "@/colors.js";
import BaseIcon from "@/components/BaseIcon.vue";
import AsideMenuList from "@/components/AsideMenuList.vue";
import { can } from '@/utils/permissions';

const CRUD_SUB_ACTIONS = new Set(["create", "edit", "show", "import", "export", "validation"]);

const itemHref = computed(() =>
  props.item.route ? route(props.item.route, props.item.routeParams ?? {}) : props.item.href
);

const isItemActive = computed(() => {
  const currentRoute = route().current();
  if (!currentRoute) {
    return false;
  }

  if (props.item.route) {
    if (route().current(props.item.route)) {
      return true;
    }

    if (props.item.route.endsWith(".index")) {
      const baseRoute = props.item.route.slice(0, -6);
      if (currentRoute.startsWith(baseRoute + ".")) {
        const subAction = currentRoute.slice(baseRoute.length + 1);
        if (baseRoute.includes(".") || CRUD_SUB_ACTIONS.has(subAction)) {
          return true;
        }
      }
    } else if (currentRoute.startsWith(props.item.route + ".")) {
      return true;
    }
  }

  return Boolean(
    props.item.resource && props.item.resource == currentRoute.split(".")[0]
  );
});

// Add activeInactiveStyle
const activeInactiveStyle = computed(() =>
  isItemActive.value ? styleStore.asideMenuItemActiveStyle : ""
);

const props = defineProps({
  item: {
    type: Object,
    required: true,
  },
  isDropdownList: Boolean,
  isAsideXlExpanded: Boolean,
  level: {
    type: Number,
    default: 0,
  },
});

const emit = defineEmits(["menu-click", "dropdown-active"]);

const styleStore = useStyleStore();

const hasColor = computed(() => props.item && props.item.color);

const asideMenuItemActiveStyle = computed(() =>
  hasColor.value ? "" : styleStore.asideMenuItemActiveStyle
);

const isDropdownActive = ref(false);

const isCollapsed = computed(() => props.isAsideXlExpanded === false);

const iconWidth = computed(() => {
  if (isCollapsed.value || props.level === 0) {
    return "w-12";
  }
  return props.level === 1 ? "w-8" : "w-7";
});

const iconSize = computed(() => {
  if (props.level === 0) {
    return 18;
  }
  return props.level === 1 ? 16 : 15;
});

const componentClass = computed(() => {
  const collapsed = isCollapsed.value;

  const levelSpacingClass =
    props.level === 0
      ? "py-3 font-medium"
      : props.level === 1
        ? `py-2 pr-3 ${collapsed ? "" : "ml-3 pl-2 border-l-2 border-indigo-200 dark:border-slate-600"} text-sm font-medium`
        : `py-1.5 pr-3 ${collapsed ? "" : "ml-6 pl-2.5 border-l border-gray-300 dark:border-slate-500"} text-xs`;

  const colorClass = hasColor.value
    ? getButtonColor(props.item.color, false, true)
    : props.level === 0
      ? `${styleStore.asideMenuItemStyle} dark:text-slate-300 dark:hover:text-white`
      : props.level === 1
        ? "text-indigo-800 hover:text-red-700 dark:text-slate-200 dark:hover:text-white"
        : "text-slate-600 hover:text-red-700 dark:text-slate-400 dark:hover:text-white";

  const activeAccentClass = isItemActive.value
    ? props.level === 0
      ? "bg-indigo-50/70 dark:bg-slate-800/70"
      : "bg-indigo-50/80 dark:bg-slate-700/60 !border-l-2 !border-indigo-600 dark:!border-blue-400"
    : "";

  const openParentClass =
    hasDropdown.value && isDropdownActive.value ? "font-semibold" : "";

  return [levelSpacingClass, colorClass, activeAccentClass, openParentClass];
});

const dropdownContainerClass = computed(() => {
  if (!isDropdownActive.value) {
    return "hidden";
  }
  return props.level === 0
    ? "block bg-gray-50/60 dark:bg-slate-800/50"
    : "block bg-gray-100/80 dark:bg-slate-900/50";
});

const isItemVisible = (i) => {
  if (i.permission) {
    return can(i.permission);
  }
  if (i.menu) {
    return i.menu.some(isItemVisible);
  }
  return !i.resource || can(i.resource + '_list');
};

const filteredMenu = computed(() => (props.item.menu || []).filter(isItemVisible));

const hasDropdown = computed(() => !!props.item.menu && filteredMenu.value.length > 0);

const menuClick = (event) => {
  emit("menu-click", event, props.item);

  if (hasDropdown.value) {
    isDropdownActive.value = !isDropdownActive.value;
  }
};

watch(
  isItemActive,
  (active) => {
    if (active) {
      emit("dropdown-active");
    }
  },
  { immediate: true }
);

const dropdownActive = () => {
  isDropdownActive.value = true;
  emit("dropdown-active");
};

</script>

<template>
  <li>
    <component :is="item.route ? Link : 'a'" :href="itemHref" :target="item.target ?? null" class="flex items-center cursor-pointer transition-colors"
      :class="componentClass" @click="menuClick" v-if="!props.item.menu || hasDropdown">
      <BaseIcon :title="item.label" v-if="item.icon" :path="item.icon" class="flex-none" :class="activeInactiveStyle"
        :w="iconWidth" h="h-6" :size="iconSize" />
      <span class="grow text-ellipsis line-clamp-1" :class="[activeInactiveStyle]">{{
        item.label }}</span>
      <BaseIcon v-if="hasDropdown" :path="isDropdownActive ? mdiChevronDown : mdiChevronRight" class="flex-none"
        :class="activeInactiveStyle" :w="level === 0 ? 'w-12' : 'w-8'" />
    </component>
    <AsideMenuList v-if="hasDropdown" :menu="item.menu" :level="level + 1" :is-aside-xl-expanded="isAsideXlExpanded" :class="[
      activeInactiveStyle,
      dropdownContainerClass,
    ]" is-dropdown-list @dropdown-active="dropdownActive" />
  </li>
</template>
