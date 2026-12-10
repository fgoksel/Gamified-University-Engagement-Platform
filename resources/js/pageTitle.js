// The tab, the history and a screen reader name the page first and the application last
// (WCAG 2.4.2). Layouts and pages set it with <Head :title="pageTitle(...)">.
export const pageTitle = (title, appName) =>
    title ? `${title} - ${appName}` : appName;
