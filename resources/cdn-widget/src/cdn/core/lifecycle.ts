import type { WidgetInstance } from '../types/widget.types';

const activeInstances = new Map<string, WidgetInstance>();
let lastActiveWidgetId: string | null = null;

export function registerInstance(widgetId: string, instance: WidgetInstance) {
  activeInstances.set(widgetId, instance);
  lastActiveWidgetId = widgetId;
}

export function unregisterInstance(widgetId: string) {
  activeInstances.delete(widgetId);
  if (lastActiveWidgetId === widgetId) {
    const keys = Array.from(activeInstances.keys());
    lastActiveWidgetId = keys.length > 0 ? keys[keys.length - 1] : null;
  }
}

export function getInstance(widgetId?: string): WidgetInstance | undefined {
  if (widgetId) {
    return activeInstances.get(widgetId);
  }
  if (lastActiveWidgetId) {
    return activeInstances.get(lastActiveWidgetId);
  }
  return activeInstances.values().next().value;
}

export function openWidget(widgetId?: string) {
  const instance = getInstance(widgetId);
  instance?.open();
}

export function closeWidget(widgetId?: string) {
  const instance = getInstance(widgetId);
  instance?.close();
}

export function toggleWidget(widgetId?: string) {
  const instance = getInstance(widgetId);
  instance?.toggle();
}

export function destroyAllWidgets() {
  activeInstances.forEach((inst) => {
    inst.destroy();
  });
  activeInstances.clear();
  lastActiveWidgetId = null;
}
