export const isRichHtml = (content) => /<(?:p|br|strong|em|u|s|h[1-3]|ol|ul|li|blockquote|pre|code|a)(?:\s|\/?>)/i.test(content);
