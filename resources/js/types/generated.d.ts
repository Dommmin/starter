declare namespace App {
    namespace Data {
        namespace Admin {
            export type LeadMagnetData = {
                id: number | null;
                updatedAt: string | null;
                slug: string;
                content: Record<
                    string,
                    {
                        title: string;
                        description: string;
                        cta_label: string;
                    }
                >;
                mediaAssetId: number | null;
                coverMediaId: number | null;
                enabled: boolean;
            };
            export type LeadMagnetEditorData = {
                magnet: App.Data.Admin.LeadMagnetData;
                locales: App.Data.Content.ContentLocalesData;
                fileOptions: App.Data.Listing.RecordOptionData[];
                coverOptions: App.Data.Listing.RecordOptionData[];
                canDelete: boolean;
                canUpdate: boolean;
            };
            export type LeadMagnetIndexData = {
                items: App.Data.Admin.LeadMagnetListItemData[];
                canCreate: boolean;
            };
            export type LeadMagnetListItemData = {
                id: number;
                title: string;
                slug: string;
                enabled: boolean;
                requests: number;
                confirmed: number;
                downloads: number;
            };
            namespace ArticleCtas {
                export type ArticleCtaEditorData = {
                    cta: App.Data.Admin.ArticleCtas.ArticleCtaFormData;
                    locales: App.Data.Content.ContentLocalesData;
                    tagOptions: App.Data.Listing.RecordOptionData[];
                    magnetOptions: App.Data.Listing.RecordOptionData[];
                    canDelete: boolean;
                    canUpdate: boolean;
                };
                export type ArticleCtaFormData = {
                    id: number | null;
                    updatedAt: string | null;
                    content: Record<
                        string,
                        {
                            title: string;
                            text: string;
                            button_label: string;
                            url: string;
                        }
                    >;
                    tagIds: number[];
                    enabled: boolean;
                    isDefault: boolean;
                    sortOrder: number;
                    leadMagnetId: number | null;
                };
                export type ArticleCtaIndexData = {
                    items: App.Data.Admin.ArticleCtas.ArticleCtaListItemData[];
                    canCreate: boolean;
                };
                export type ArticleCtaListItemData = {
                    id: number;
                    title: string;
                    tags: string[];
                    enabled: boolean;
                    isDefault: boolean;
                    sortOrder: number;
                };
            }
            namespace ArticleSeries {
                export type ArticleSeriesEditorData = {
                    series: App.Data.Admin.ArticleSeries.ArticleSeriesFormData;
                    locales: App.Data.Content.ContentLocalesData;
                    canDelete: boolean;
                    canUpdate: boolean;
                };
                export type ArticleSeriesFormData = {
                    id: number | null;
                    updatedAt: string | null;
                    name: Record<string, string>;
                };
                export type ArticleSeriesIndexData = {
                    items: App.Data.Admin.ArticleSeries.ArticleSeriesListItemData[];
                    canCreate: boolean;
                };
                export type ArticleSeriesListItemData = {
                    id: number;
                    name: string;
                    articlesCount: number;
                };
            }
            namespace Articles {
                export type ArticleAbilitiesData = {
                    create: boolean;
                    update: boolean;
                    publish: boolean;
                    delete: boolean;
                    suggestSeo: boolean;
                    suggestTranslation: boolean;
                    rewriteText: boolean;
                    duplicate: boolean;
                    publishLocked: boolean;
                };
                export type ArticleEditorData = {
                    article: App.Data.Admin.Articles.ArticleFormData;
                    locales: App.Data.Content.ContentLocalesData;
                    can: App.Data.Admin.Articles.ArticleAbilitiesData;
                    previewUrls: Record<string, string>;
                    tagOptions: App.Data.Listing.RecordOptionData[];
                    maxTags: number;
                    trashDays: number;
                    seriesOptions: App.Data.Listing.RecordOptionData[];
                    defaultContentFormat: App.Enums.ContentFormat;
                };
                export type ArticleFormData = {
                    id: number | null;
                    updatedAt: string | null;
                    coverMediaId: number | null;
                    translations: Record<
                        string,
                        App.Data.Admin.Articles.ArticleTranslationFormData
                    >;
                    tagIds: number[];
                    commentsEnabled: boolean;
                    seriesId: number | null;
                    seriesPart: number | null;
                };
                export type ArticleIndexData = {
                    items: App.Data.Admin.Articles.ArticleListItemData[];
                    pagination: App.Data.Listing.ListPaginationData;
                    filters: App.Data.Admin.Articles.ArticleListFiltersData;
                    locales: App.Data.Content.ContentLocalesData;
                    can: App.Data.Admin.Articles.ArticleAbilitiesData;
                };
                export type ArticleListFiltersData = {
                    search: string;
                    sort: 'title' | 'updated_at';
                    direction: 'asc' | 'desc';
                    status: 'all' | 'draft' | 'published' | 'scheduled';
                    locale: string;
                };
                export type ArticleListItemData = {
                    id: number;
                    title: string;
                    slug: string;
                    status: App.Enums.PublicationStatus;
                    scheduled: boolean;
                    publishedAt: string | null;
                    locale: string;
                    locales: string[];
                    updatedAt: string | null;
                    hasPublished: boolean;
                };
                export type ArticleTranslationFormData = {
                    title: string;
                    slug: string;
                    excerpt: string | null;
                    metaDescription: string | null;
                    body: { [key: string]: unknown } | null;
                    bodyMarkdown: string | null;
                    status: App.Enums.PublicationStatus;
                    publishedOn: string | null;
                    seoTitle: string | null;
                    focusKeyword: string | null;
                    noindex: boolean;
                    ogImageMediaId: number | null;
                };
            }
            namespace Assistant {
                export type ChatConversationData = {
                    id: string;
                    title: string;
                    updatedAt: string | null;
                };
                export type ChatMessageData = {
                    role: string;
                    content: string;
                    createdAt: string | null;
                };
                export type ChatPageData = {
                    conversations: App.Data.Admin.Assistant.ChatConversationData[];
                    conversationId: string | null;
                    messages: App.Data.Admin.Assistant.ChatMessageData[];
                    run: App.Data.Admin.Assistant.ChatRunData | null;
                    changeSets: App.Data.ChangeLog.ChangeSetData[];
                    available: boolean;
                    reason: string | null;
                };
                export type ChatRunData = {
                    id: number;
                    status: App.Enums.ChatRunStatus;
                    error: string | null;
                    updatedAt: string | null;
                };
                export type FaqSuggestionData = {
                    items: App.Data.Admin.Assistant.FaqSuggestionItemData[];
                };
                export type FaqSuggestionItemData = {
                    question: string;
                    answer: string;
                };
                export type MediaAltTextSuggestionData = {
                    alt: string;
                };
                export type SeoMetaSuggestionData = {
                    metaDescription: string;
                    slug: string;
                };
                export type TextRewriteSuggestionData = {
                    text: string;
                };
                export type ThemeProposalData = {
                    url: string;
                };
                export type TranslationSuggestionData = {
                    title: string;
                    excerpt: string | null;
                    metaDescription: string;
                    body: Record<string, any> | string | null;
                };
            }
            namespace Audit {
                export type AuditActorOptionData = {
                    id: number;
                    name: string;
                };
                export type AuditChangeData = {
                    field: string;
                    old: string | null;
                    new: string | null;
                    redacted: boolean;
                };
                export type AuditLogIndexData = {
                    items: App.Data.Admin.Audit.AuditLogListItemData[];
                    pagination: App.Data.Listing.ListPaginationData;
                    filters: App.Data.Admin.Audit.AuditLogListFiltersData;
                    actions: App.Enums.AuditAction[];
                    subjectTypes: string[];
                    actors: App.Data.Admin.Audit.AuditActorOptionData[];
                };
                export type AuditLogListFiltersData = {
                    search: string;
                    sort: 'created_at';
                    direction: 'asc' | 'desc';
                    action: 'all' | App.Enums.AuditAction;
                    subject_type: string;
                    subject_id: string;
                    actor: string;
                    from: string;
                    to: string;
                };
                export type AuditLogListItemData = {
                    id: number;
                    createdAt: string | null;
                    actorName: string | null;
                    action: App.Enums.AuditAction;
                    subjectType: string;
                    subjectId: number | null;
                    subjectUrl: string | null;
                    changedFields: string[];
                    changes: App.Data.Admin.Audit.AuditChangeData[];
                };
                export type RecordHistoryData = {
                    entries: App.Data.Admin.Audit.AuditLogListItemData[];
                    limit: number;
                    subjectType: string | null;
                    subjectId: number | null;
                };
            }
            namespace Contact {
                export type ContactMessageAbilitiesData = {
                    retry: boolean;
                    delete: boolean;
                    update: boolean;
                    suggestReply: boolean;
                };
                export type ContactMessageDetailData = {
                    id: number;
                    name: string;
                    email: string;
                    message: string;
                    locale: string;
                    status: App.Enums.ContactMessageStatus;
                    attempts: number;
                    lastError: string | null;
                    sentAt: string | null;
                    createdAt: string | null;
                    webhookStatus: App.Enums.ContactWebhookStatus | null;
                    webhookAttempts: number;
                    formTitle: string | null;
                    extraFields: App.Data.Admin.Contact.ContactMessageExtraFieldData[];
                    leadStatus: App.Enums.LeadStatus;
                    internalNotes: string | null;
                    source: App.Data.Admin.Contact.ContactMessageSourceData | null;
                };
                export type ContactMessageExtraFieldData = {
                    label: string;
                    value: string;
                };
                export type ContactMessageIndexData = {
                    items: App.Data.Admin.Contact.ContactMessageListItemData[];
                    pagination: App.Data.Listing.ListPaginationData;
                    filters: App.Data.Admin.Contact.ContactMessageListFiltersData;
                    can: App.Data.Admin.Contact.ContactMessageListAbilitiesData;
                    exportMaxRows: number;
                };
                export type ContactMessageListAbilitiesData = {
                    delete: boolean;
                    export: boolean;
                };
                export type ContactMessageListFiltersData = {
                    search: string;
                    sort: 'created_at';
                    direction: 'asc' | 'desc';
                    status: 'all' | App.Enums.ContactMessageStatus;
                    category: 'all' | App.Enums.ContactMessageCategory;
                };
                export type ContactMessageListItemData = {
                    id: number;
                    name: string;
                    email: string;
                    locale: string;
                    status: App.Enums.ContactMessageStatus;
                    attempts: number;
                    category: App.Enums.ContactMessageCategory | null;
                    createdAt: string | null;
                    leadStatus: App.Enums.LeadStatus;
                };
                export type ContactMessageShowData = {
                    contactMessage: App.Data.Admin.Contact.ContactMessageDetailData;
                    can: App.Data.Admin.Contact.ContactMessageAbilitiesData;
                };
                export type ContactMessageSourceData = {
                    channel: App.Enums.LeadChannel;
                    referrer: string | null;
                    landing: string | null;
                    page: string | null;
                    campaign: string | null;
                };
            }
            namespace ContactForms {
                export type ContactFormEditorData = {
                    form: App.Data.Admin.ContactForms.ContactFormFormData;
                    locales: App.Data.Content.ContentLocalesData;
                    canDelete: boolean;
                    maxFields: number;
                    maxOptions: number;
                };
                export type ContactFormFieldFormData = {
                    key: string;
                    type: App.Enums.ContactFieldType;
                    required: boolean;
                    label: Record<string, string>;
                    options: string;
                };
                export type ContactFormFormData = {
                    id: number | null;
                    updatedAt: string | null;
                    key: string;
                    enabled: boolean;
                    title: Record<string, string>;
                    fields: App.Data.Admin.ContactForms.ContactFormFieldFormData[];
                    configuration: App.Data.Contact.ContactFormConfiguration | null;
                };
                export type ContactFormIndexData = {
                    items: App.Data.Admin.ContactForms.ContactFormListItemData[];
                    canCreate: boolean;
                    canUpdate: boolean;
                };
                export type ContactFormListItemData = {
                    id: number;
                    key: string;
                    title: string;
                    enabled: boolean;
                    fieldsCount: number;
                };
            }
            namespace Content {
                export type CatalogOrderData = {
                    items: App.Data.Admin.Content.CatalogOrderItemData[];
                    canReorder: boolean;
                };
                export type CatalogOrderItemData = {
                    id: number;
                    label: string;
                    published: boolean;
                };
            }
            namespace Dashboard {
                export type AttentionData = {
                    failedMessages: number | null;
                    quarantinedMedia: number | null;
                    rejectedMedia: number | null;
                    scheduledSoon: number | null;
                    scheduledSoonInArticles: boolean;
                    staleDrafts: number | null;
                    adminsWithoutTwoFactor: number | null;
                    soonHours: number;
                    staleDays: number;
                };
                export type ContactCountsData = {
                    recent: number;
                    failed: number;
                    recentDays: number;
                    previous: number;
                    daily: App.Data.Admin.Dashboard.ContactDayData[];
                    chartDays: number;
                };
                export type ContactDayData = {
                    date: string;
                    delivered: number;
                    undelivered: number;
                };
                export type ContentStatusCountsData = {
                    published: number;
                    drafts: number;
                    scheduled: number;
                };
                export type DashboardOverviewData = {
                    siteName: string;
                    contentLocale: string;
                    articles: App.Data.Admin.Dashboard.ContentStatusCountsData | null;
                    pages: App.Data.Admin.Dashboard.ContentStatusCountsData | null;
                    contact: App.Data.Admin.Dashboard.ContactCountsData | null;
                    quarantinedMedia: number | null;
                    recentActivity:
                        | App.Data.Admin.Audit.AuditLogListItemData[]
                        | null;
                    publishing: App.Data.Admin.Dashboard.PublishingData | null;
                    attention: App.Data.Admin.Dashboard.AttentionData | null;
                    canCreateArticles: boolean;
                    canCreatePages: boolean;
                    layout: App.Data.Admin.Dashboard.DashboardWidgetData[];
                    publishingChart:
                        | App.Data.Admin.Dashboard.PublishingDayData[]
                        | null;
                    topTags: App.Data.Admin.Dashboard.TopTagData[] | null;
                    notFound:
                        | App.Data.Admin.Dashboard.NotFoundPathData[]
                        | null;
                };
                export type DashboardWidgetData = {
                    id: string;
                    visible: boolean;
                    range: number | null;
                    ranges: number[];
                };
                export type NotFoundPathData = {
                    path: string;
                    hits: number;
                };
                export type PublishingData = {
                    recent: number;
                    previous: number;
                    days: number;
                    nextScheduledAt: string | null;
                };
                export type PublishingDayData = {
                    date: string;
                    count: number;
                };
                export type TopTagData = {
                    name: string;
                    count: number;
                };
            }
            namespace Faqs {
                export type FaqAbilitiesData = {
                    create: boolean;
                    update: boolean;
                    delete: boolean;
                    import: boolean;
                    suggestFaqs: boolean;
                    duplicate: boolean;
                };
                export type FaqEditorData = {
                    faq: App.Data.Admin.Faqs.FaqFormData;
                    can: App.Data.Admin.Faqs.FaqAbilitiesData;
                    locales: App.Data.Content.ContentLocalesData;
                };
                export type FaqFormData = {
                    id: number | null;
                    updatedAt: string | null;
                    question: string | null;
                    answer: string | null;
                    locale: string | null;
                    position: number | null;
                    published: boolean;
                };
                export type FaqIndexData = {
                    items: App.Data.Admin.Faqs.FaqListItemData[];
                    pagination: App.Data.Listing.ListPaginationData;
                    filters: App.Data.Admin.Faqs.FaqListFiltersData;
                    can: App.Data.Admin.Faqs.FaqAbilitiesData;
                    locales: App.Data.Content.ContentLocalesData;
                };
                export type FaqListFiltersData = {
                    search: string;
                    sort: 'question' | 'position' | 'created_at';
                    direction: 'asc' | 'desc';
                    published: 'all' | 'yes' | 'no';
                };
                export type FaqListItemData = {
                    id: number;
                    question: string;
                    position: number | null;
                    published: boolean;
                    createdAt: string | null;
                    updatedAt: string | null;
                };
                export type FaqOrderData = {
                    items: App.Data.Admin.Faqs.FaqOrderItemData[];
                    canReorder: boolean;
                    locales: App.Data.Content.ContentLocalesData;
                };
                export type FaqOrderItemData = {
                    id: number;
                    question: string;
                    locale: string | null;
                    published: boolean;
                };
            }
            namespace HomeSections {
                export type HomeContactFormOptionData = {
                    key: string;
                    title: string;
                };
                export type HomePageOptionData = {
                    id: number;
                    title: string;
                };
                export type HomeSectionAbilitiesData = {
                    view: boolean;
                    update: boolean;
                    reorder: boolean;
                };
                export type HomeSectionEditorData = {
                    section: App.Data.Admin.HomeSections.HomeSectionFormData;
                    locale: App.Data.Content.ContentLocaleData;
                    linkTargets: App.Enums.HomeLinkTarget[];
                    pages: App.Data.Admin.HomeSections.HomePageOptionData[];
                    can: App.Data.Admin.HomeSections.HomeSectionAbilitiesData;
                    contactForms: App.Data.Admin.HomeSections.HomeContactFormOptionData[];
                    projects: App.Data.Listing.RecordOptionData[];
                    services: App.Data.Listing.RecordOptionData[];
                };
                export type HomeSectionFormData = {
                    id: number;
                    locale: string;
                    enabled: boolean;
                    updatedAt: string | null;
                } & (
                    | { type: 'hero'; content: App.Data.Home.HeroContentData }
                    | {
                          type: 'features';
                          content: App.Data.Home.FeaturesContentData;
                      }
                    | { type: 'faq'; content: App.Data.Home.FaqContentData }
                    | {
                          type: 'testimonials';
                          content: App.Data.Home.TestimonialsContentData;
                      }
                    | {
                          type: 'latest_articles';
                          content: App.Data.Home.LatestArticlesContentData;
                      }
                    | {
                          type: 'contact';
                          content: App.Data.Home.ContactContentData;
                      }
                    | { type: 'cta'; content: App.Data.Home.CtaContentData }
                    | {
                          type: 'portfolio';
                          content: App.Data.Home.PortfolioContentData;
                      }
                    | { type: 'team'; content: App.Data.Home.TeamContentData }
                    | {
                          type: 'pricing';
                          content: App.Data.Home.PricingContentData;
                      }
                    | {
                          type: 'services';
                          content: App.Data.Home.ServicesContentData;
                      }
                    | {
                          type: 'switcher';
                          content: App.Data.Home.SwitcherContentData;
                      }
                );
                export type HomeSectionIndexData = {
                    items: App.Data.Admin.HomeSections.HomeSectionListItemData[];
                    locale: string;
                    locales: App.Data.Content.ContentLocalesData;
                    can: App.Data.Admin.HomeSections.HomeSectionAbilitiesData;
                };
                export type HomeSectionListItemData = {
                    id: number;
                    type: App.Enums.HomeSectionType;
                    anchor: App.Enums.HomeSectionAnchor;
                    enabled: boolean;
                    position: number;
                    title: string | null;
                    updatedAt: string | null;
                };
            }
            namespace Import {
                export type ImportPreviewData = {
                    fileName: string;
                    fileErrors: string[];
                    rows: App.Data.Admin.Import.ImportRowData[];
                    total: number;
                    invalid: number;
                    token: string | null;
                };
                export type ImportRowData = {
                    line: number;
                    label: string;
                    errors: string[];
                };
                export type ImportScreenData = {
                    module: 'faqs' | 'redirects' | 'tags';
                    columns: string[];
                    requiredColumns: string[];
                    maxRows: number;
                    maxKilobytes: number;
                    preview: App.Data.Admin.Import.ImportPreviewData | null;
                };
            }
            namespace Media {
                export type MediaAssetAbilitiesData = {
                    create: boolean;
                    update: boolean;
                    delete: boolean;
                    suggestAlt: boolean;
                };
                export type MediaAssetDetailData = {
                    id: number;
                    updatedAt: string | null;
                    originalName: string;
                    mime: string;
                    isImage: boolean;
                    size: number;
                    width: number | null;
                    height: number | null;
                    checksum: string;
                    status: App.Enums.MediaStatus;
                    scanError: string | null;
                    alt: string | null;
                    ownerName: string | null;
                    createdAt: string | null;
                    image: App.Data.Media.MediaImageData | null;
                    variants: App.Data.Admin.Media.MediaVariantData[];
                    downloadUrl: string | null;
                };
                export type MediaAssetEditorData = {
                    asset: App.Data.Admin.Media.MediaAssetDetailData;
                    can: App.Data.Admin.Media.MediaAssetAbilitiesData;
                };
                export type MediaAssetIndexData = {
                    items: App.Data.Admin.Media.MediaAssetListItemData[];
                    pagination: App.Data.Listing.ListPaginationData;
                    filters: App.Data.Admin.Media.MediaAssetListFiltersData;
                    can: App.Data.Admin.Media.MediaAssetAbilitiesData;
                    upload: App.Data.Admin.Media.MediaUploadRulesData;
                };
                export type MediaAssetListFiltersData = {
                    search: string;
                    sort: 'original_name' | 'size' | 'created_at';
                    direction: 'asc' | 'desc';
                    status: 'all' | 'quarantine' | 'clean' | 'rejected';
                    type: 'all' | 'image' | 'document';
                };
                export type MediaAssetListItemData = {
                    id: number;
                    originalName: string;
                    mime: string;
                    isImage: boolean;
                    size: number;
                    width: number | null;
                    height: number | null;
                    status: App.Enums.MediaStatus;
                    hasScanError: boolean;
                    alt: string | null;
                    thumbnailUrl: string | null;
                    createdAt: string | null;
                };
                export type MediaPickerData = {
                    items: App.Data.Admin.Media.MediaPickerItemData[];
                    pagination: App.Data.Listing.ListPaginationData;
                };
                export type MediaPickerItemData = {
                    id: number;
                    name: string;
                    alt: string | null;
                    thumbnailUrl: string;
                    width: number;
                    height: number;
                };
                export type MediaUploadRulesData = {
                    maxBytes: number;
                    extensions: string[];
                };
                export type MediaVariantData = {
                    format: string;
                    width: number;
                    height: number;
                    size: number;
                    url: string;
                };
            }
            namespace Menu {
                export type AdminMenuGroupData = {
                    id: string;
                    label: string | null;
                    defaultOpen: boolean;
                    items: App.Data.Admin.Menu.AdminMenuItemData[];
                };
                export type AdminMenuItemData = {
                    id: string;
                    label: string;
                    href: string;
                    icon: string;
                    keywords: string[];
                    searchOnly: boolean;
                    children: App.Data.Admin.Menu.AdminMenuItemData[];
                };
            }
            namespace Navigation {
                export type MenuAbilitiesData = {
                    create: boolean;
                    update: boolean;
                    reorder: boolean;
                    delete: boolean;
                };
                export type MenuAnchorOptionData = {
                    anchor: string;
                    sectionType: App.Enums.HomeSectionType;
                    enabled: boolean;
                };
                export type MenuIndexData = {
                    location: App.Enums.MenuLocation;
                    locale: string;
                    locales: App.Data.Content.ContentLocalesData;
                    items: App.Data.Admin.Navigation.MenuTreeItemData[];
                    can: App.Data.Admin.Navigation.MenuAbilitiesData;
                };
                export type MenuItemEditorData = {
                    item: App.Data.Admin.Navigation.MenuItemFormData;
                    locales: App.Data.Content.ContentLocalesData;
                    pages: App.Data.Admin.Navigation.MenuTargetOptionData[];
                    articles: App.Data.Admin.Navigation.MenuTargetOptionData[];
                    parents: App.Data.Admin.Navigation.MenuParentOptionData[];
                    homeAnchors: App.Data.Admin.Navigation.MenuAnchorOptionData[];
                    can: App.Data.Admin.Navigation.MenuAbilitiesData;
                };
                export type MenuItemFormData = {
                    id: number | null;
                    updatedAt: string | null;
                    location: App.Enums.MenuLocation;
                    locale: string;
                    parentId: number | null;
                    type: App.Enums.MenuItemType;
                    pageId: number | null;
                    articleId: number | null;
                    anchor: string | null;
                    url: string | null;
                    label: string | null;
                    openInNewTab: boolean;
                    targetMissing: boolean;
                    draftTarget: boolean;
                    hasChildren: boolean;
                };
                export type MenuParentOptionData = {
                    id: number;
                    label: string | null;
                    type: App.Enums.MenuItemType;
                };
                export type MenuTargetOptionData = {
                    id: number;
                    title: string;
                    draft: boolean;
                };
                export type MenuTreeItemData = {
                    id: number;
                    type: App.Enums.MenuItemType;
                    label: string | null;
                    anchor: string | null;
                    url: string | null;
                    openInNewTab: boolean;
                    targetMissing: boolean;
                    draftTarget: boolean;
                    hidden: boolean;
                    children: App.Data.Admin.Navigation.MenuTreeItemData[];
                };
            }
            namespace Notifications {
                export type NotificationCenterData = {
                    unread: number;
                    items: App.Data.Admin.Notifications.PanelNotificationData[];
                };
                export type PanelNotificationData = {
                    id: string;
                    kind: App.Enums.PanelNotificationKind;
                    label: string | null;
                    url: string | null;
                    read: boolean;
                    createdAt: string;
                };
            }
            namespace Pages {
                export type ContentBlockData = {
                    id: number;
                    name: string;
                    type: string;
                    uses: number;
                };
                export type PageAbilitiesData = {
                    create: boolean;
                    update: boolean;
                    publish: boolean;
                    delete: boolean;
                    suggestSeo: boolean;
                    suggestTranslation: boolean;
                    rewriteText: boolean;
                    duplicate: boolean;
                    publishLocked: boolean;
                };
                export type PageEditorData = {
                    page: App.Data.Admin.Pages.PageFormData;
                    locales: App.Data.Content.ContentLocalesData;
                    can: App.Data.Admin.Pages.PageAbilitiesData;
                    previewUrls: Record<string, string>;
                    trashDays: number;
                    defaultContentFormat: App.Enums.ContentFormat;
                };
                export type PageFormData = {
                    id: number | null;
                    updatedAt: string | null;
                    translations: Record<
                        string,
                        App.Data.Admin.Pages.PageTranslationFormData
                    >;
                    layoutMode: string;
                };
                export type PageIndexData = {
                    items: App.Data.Admin.Pages.PageListItemData[];
                    pagination: App.Data.Listing.ListPaginationData;
                    filters: App.Data.Admin.Pages.PageListFiltersData;
                    locales: App.Data.Content.ContentLocalesData;
                    can: App.Data.Admin.Pages.PageAbilitiesData;
                };
                export type PageListFiltersData = {
                    search: string;
                    sort: 'title' | 'updated_at';
                    direction: 'asc' | 'desc';
                    status: 'all' | 'draft' | 'published';
                    locale: string;
                };
                export type PageListItemData = {
                    id: number;
                    title: string;
                    slug: string;
                    status: App.Enums.PublicationStatus;
                    locale: string;
                    locales: string[];
                    updatedAt: string | null;
                    hasPublished: boolean;
                };
                export type PageSectionEditorData = {
                    pageId: number;
                    pageTitle: string | null;
                    editor: App.Data.Admin.HomeSections.HomeSectionEditorData;
                    sharedUses: number | null;
                    publishLocked: boolean;
                    blockPublishLocked: boolean;
                };
                export type PageSectionsIndexData = {
                    pageId: number;
                    pageTitle: string | null;
                    locale: string;
                    locales: App.Data.Content.ContentLocalesData;
                    items: App.Data.Admin.HomeSections.HomeSectionListItemData[];
                    availableTypes: string[];
                    canUpdate: boolean;
                    blocks: App.Data.Admin.Pages.ContentBlockData[];
                    sharedSectionIds: number[];
                    publishLocked: boolean;
                    lockedSectionIds: number[];
                };
                export type PageTranslationFormData = {
                    title: string;
                    slug: string;
                    metaDescription: string | null;
                    body: { [key: string]: unknown } | null;
                    bodyMarkdown: string | null;
                    status: App.Enums.PublicationStatus;
                    publishedAt: string | null;
                    seoTitle: string | null;
                    focusKeyword: string | null;
                    noindex: boolean;
                    ogImageMediaId: number | null;
                };
            }
            namespace PreviewLinks {
                export type PreviewLinkListItemData = {
                    id: number;
                    locale: string;
                    expiresAt: string;
                    authorName: string | null;
                };
            }
            namespace Projects {
                export type ProjectAbilitiesData = {
                    create: boolean;
                    update: boolean;
                    delete: boolean;
                };
                export type ProjectEditorData = {
                    project: App.Data.Admin.Projects.ProjectFormData;
                    locales: App.Data.Content.ContentLocalesData;
                    can: App.Data.Admin.Projects.ProjectAbilitiesData;
                    servicesOptions: App.Data.Listing.RecordOptionData[];
                    servicesOptionsTruncated: boolean;
                };
                export type ProjectFormData = {
                    id: number | null;
                    updatedAt: string | null;
                    name: string | null;
                    problem: string | null;
                    solution: string | null;
                    outcome: string | null;
                    coverMediaId: number | null;
                    slug: string | null;
                    published: boolean;
                    serviceIds: number[];
                    translations: App.Data.Admin.Projects.ProjectTranslationFormData[];
                    seoTitle: string | null;
                    seoDescription: string | null;
                    noindex: boolean;
                    ogImageMediaId: number | null;
                    body: Record<string, any> | null;
                };
                export type ProjectIndexData = {
                    items: App.Data.Admin.Projects.ProjectListItemData[];
                    pagination: App.Data.Listing.ListPaginationData;
                    filters: App.Data.Admin.Projects.ProjectListFiltersData;
                    can: App.Data.Admin.Projects.ProjectAbilitiesData;
                };
                export type ProjectListFiltersData = {
                    search: string;
                    sort: 'created_at';
                    direction: 'asc' | 'desc';
                };
                export type ProjectListItemData = {
                    id: number;
                    name: string;
                    slug: string;
                    published: boolean;
                    createdAt: string | null;
                    updatedAt: string | null;
                };
                export type ProjectTranslationFormData = {
                    locale: string;
                    name: string;
                    problem: string | null;
                    solution: string | null;
                    outcome: string | null;
                    slug: string;
                    seoTitle: string | null;
                    seoDescription: string | null;
                    noindex: boolean;
                    body: Record<string, any> | null;
                };
            }
            namespace Quality {
                export type ContentIssueData = {
                    id: string;
                    type: App.Enums.ContentIssueType;
                    label: string;
                    locale: string | null;
                    editUrl: string | null;
                    detail: string | null;
                };
                export type ContentQualityData = {
                    issues: App.Data.Admin.Quality.ContentIssueData[];
                    total: number;
                    audit: App.Data.Admin.Quality.SeoAuditData | null;
                    canRunAudit: boolean;
                };
                export type SeoAuditData = {
                    status: App.Enums.SeoAuditStatus;
                    checkedAt: string;
                    pages: number;
                    total: number;
                    issues: App.Data.Admin.Quality.SeoAuditIssueData[];
                };
                export type SeoAuditIssueData = {
                    severity: string;
                    check: string;
                    url: string;
                    detail: string;
                };
            }
            namespace Redirects {
                export type NotFoundLogIndexData = {
                    items: App.Data.Admin.Redirects.NotFoundLogItemData[];
                    canCreateRedirect: boolean;
                    canDismiss: boolean;
                };
                export type NotFoundLogItemData = {
                    id: number;
                    path: string;
                    hits: number;
                    lastReferer: string | null;
                    lastSeenAt: string | null;
                };
                export type RedirectAbilitiesData = {
                    create: boolean;
                    update: boolean;
                    delete: boolean;
                    import: boolean;
                };
                export type RedirectEditorData = {
                    redirect: App.Data.Admin.Redirects.RedirectFormData;
                    can: App.Data.Admin.Redirects.RedirectAbilitiesData;
                };
                export type RedirectFormData = {
                    id: number | null;
                    updatedAt: string | null;
                    sourcePath: string | null;
                    target: string | null;
                    statusCode: App.Enums.RedirectStatus;
                    isActive: boolean;
                };
                export type RedirectIndexData = {
                    items: App.Data.Admin.Redirects.RedirectListItemData[];
                    pagination: App.Data.Listing.ListPaginationData;
                    filters: App.Data.Admin.Redirects.RedirectListFiltersData;
                    can: App.Data.Admin.Redirects.RedirectAbilitiesData;
                };
                export type RedirectListFiltersData = {
                    search: string;
                    sort: 'source_path' | 'hits' | 'last_hit_at' | 'updated_at';
                    direction: 'asc' | 'desc';
                    is_active: 'all' | 'yes' | 'no';
                };
                export type RedirectListItemData = {
                    id: number;
                    sourcePath: string;
                    target: string;
                    statusCode: App.Enums.RedirectStatus;
                    isActive: boolean;
                    hits: number;
                    lastHitAt: string | null;
                    createdAt: string | null;
                    updatedAt: string | null;
                };
            }
            namespace Revisions {
                export type RevisionDiffData = {
                    fields: App.Data.Admin.Revisions.RevisionDiffFieldData[];
                };
                export type RevisionDiffFieldData = {
                    locale: string | null;
                    field: string;
                    lines: App.Data.Admin.Revisions.RevisionDiffLineData[];
                };
                export type RevisionDiffLineData = {
                    type: 'same' | 'removed' | 'added' | 'skipped';
                    text: string;
                };
                export type RevisionListItemData = {
                    id: number;
                    createdAt: string;
                    authorName: string | null;
                    titles: string[];
                    showUrl: string;
                    restoreUrl: string | null;
                };
            }
            namespace Roles {
                export type PermissionSectionData = {
                    id: string;
                    label: string;
                    view: string[];
                    edit: string[];
                    full: string[];
                };
                export type RoleAbilitiesData = {
                    update: boolean;
                    delete: boolean;
                    copy: boolean;
                };
                export type RoleEditorData = {
                    role: App.Data.Admin.Roles.RoleFormData | null;
                    sections: App.Data.Admin.Roles.PermissionSectionData[];
                    grantable: string[];
                    templates: App.Data.Admin.Roles.RoleTemplateData[];
                    can: App.Data.Admin.Roles.RoleAbilitiesData;
                    readOnlyReason: App.Enums.RoleReadOnlyReason | null;
                };
                export type RoleFormData = {
                    id: number;
                    name: string;
                    builtIn: boolean;
                    usersCount: number;
                    permissions: string[];
                    version: string;
                };
                export type RoleIndexAbilitiesData = {
                    create: boolean;
                };
                export type RoleIndexData = {
                    items: App.Data.Admin.Roles.RoleRowData[];
                    can: App.Data.Admin.Roles.RoleIndexAbilitiesData;
                };
                export type RoleRowData = {
                    id: number;
                    name: string;
                    label: string;
                    builtIn: boolean;
                    usersCount: number;
                    can: App.Data.Admin.Roles.RoleAbilitiesData;
                };
                export type RoleTemplateData = {
                    value: string;
                    label: string;
                    permissions: string[];
                };
            }
            namespace SavedViews {
                export type SavedListViewData = {
                    id: number;
                    name: string;
                    url: string;
                };
                export type SavedListViewsData = {
                    views: App.Data.Admin.SavedViews.SavedListViewData[];
                    max: number;
                };
            }
            namespace Search {
                export type AdminSearchData = {
                    query: string;
                    results: App.Data.Admin.Search.AdminSearchResultData[];
                };
                export type AdminSearchResultData = {
                    type:
                        | 'pages'
                        | 'articles'
                        | 'tags'
                        | 'faqs'
                        | 'media'
                        | 'users';
                    id: number;
                    label: string;
                    description: string | null;
                    url: string | null;
                };
                export type ContentLinkSearchData = {
                    results: App.Data.Search.PublicSearchResultData[];
                };
                export type SearchConnectionData = {
                    connected: boolean;
                    siteUrl: string | null;
                    clientEmail: string | null;
                    canManage: boolean;
                    suggestedSiteUrl: string;
                };
                export type SearchReportData = {
                    error: App.Enums.SearchReportError | null;
                    from: string | null;
                    to: string | null;
                    clicks: number;
                    impressions: number;
                    ctr: number;
                    position: number;
                    queries: App.Data.Admin.Search.SearchRowData[];
                    pages: App.Data.Admin.Search.SearchRowData[];
                };
                export type SearchRowData = {
                    key: string;
                    clicks: number;
                    impressions: number;
                    ctr: number;
                    position: number;
                };
            }
            namespace Services {
                export type ServiceAbilitiesData = {
                    create: boolean;
                    update: boolean;
                    delete: boolean;
                };
                export type ServiceEditorData = {
                    service: App.Data.Admin.Services.ServiceFormData;
                    locales: App.Data.Content.ContentLocalesData;
                    can: App.Data.Admin.Services.ServiceAbilitiesData;
                };
                export type ServiceFormData = {
                    id: number | null;
                    updatedAt: string | null;
                    name: string | null;
                    description: string | null;
                    coverMediaId: number | null;
                    slug: string | null;
                    published: boolean;
                    translations: App.Data.Admin.Services.ServiceTranslationFormData[];
                    seoTitle: string | null;
                    seoDescription: string | null;
                    noindex: boolean;
                    ogImageMediaId: number | null;
                    body: Record<string, any> | null;
                };
                export type ServiceIndexData = {
                    items: App.Data.Admin.Services.ServiceListItemData[];
                    pagination: App.Data.Listing.ListPaginationData;
                    filters: App.Data.Admin.Services.ServiceListFiltersData;
                    can: App.Data.Admin.Services.ServiceAbilitiesData;
                };
                export type ServiceListFiltersData = {
                    search: string;
                    sort: 'created_at';
                    direction: 'asc' | 'desc';
                };
                export type ServiceListItemData = {
                    id: number;
                    name: string;
                    slug: string;
                    published: boolean;
                    createdAt: string | null;
                    updatedAt: string | null;
                };
                export type ServiceTranslationFormData = {
                    locale: string;
                    name: string;
                    description: string;
                    slug: string;
                    seoTitle: string | null;
                    seoDescription: string | null;
                    noindex: boolean;
                    body: Record<string, any> | null;
                };
            }
            namespace Settings {
                export type SiteSettingTranslationFormData = {
                    tagline: string | null;
                    footerText: string | null;
                    seoTitle: string | null;
                    seoDescription: string | null;
                    autoReplyText: string | null;
                    announcementText: string | null;
                    announcementLinkLabel: string | null;
                    cookieBannerTitle: string | null;
                    cookieBannerDescription: string | null;
                };
                export type SiteSettingsEditorData = {
                    settings: App.Data.Admin.Settings.SiteSettingsFormData;
                    locales: App.Data.Content.ContentLocalesData;
                    socialNetworks: App.Data.Admin.Settings.SocialNetworkOptionData[];
                    themes: string[];
                    themeNames: Record<string, string>;
                    themeDescriptions: Record<string, string>;
                    themeEffects: Record<string, string>;
                    activeTheme: string;
                    previewTheme: string | null;
                    canUpdate: boolean;
                };
                export type SiteSettingsFormData = {
                    updatedAt: string | null;
                    siteName: string;
                    logoMediaId: number | null;
                    ogImageMediaId: number | null;
                    contactEmail: string | null;
                    contactPhone: string | null;
                    addressLine: string | null;
                    postalCode: string | null;
                    city: string | null;
                    countryCode: string | null;
                    contactRecipientEmail: string | null;
                    socialLinks: {
                        [network in App.Enums.SocialNetwork]: string;
                    };
                    translations: Record<
                        string,
                        App.Data.Admin.Settings.SiteSettingTranslationFormData
                    >;
                    theme: string | null;
                    defaultTheme: App.Enums.ThemePreference;
                    faviconMediaId: number | null;
                    appIconMediaId: number | null;
                    taxId: string | null;
                    mapUrl: string | null;
                    mapLatitude: number | null;
                    mapLongitude: number | null;
                    openingHours: {
                        [day in App.Enums.Weekday]: {
                            opens: string;
                            closes: string;
                        };
                    };
                    googleSiteVerification: string | null;
                    plausibleDomain: string | null;
                    contactRecipients: string[];
                    contactAutoReply: boolean;
                    leadReminder: App.Enums.LeadReminderDelay;
                    defaultContentFormat: App.Enums.ContentFormat;
                    showLoginLink: boolean;
                    stickyHeader: boolean;
                    opsAlertEmails: string | null;
                    opsReportEmails: string | null;
                    announcementEnabled: boolean;
                    articleDisplay: {
                        reading_time: boolean;
                        toc: boolean;
                        related: boolean;
                        neighbours: boolean;
                        updated_at: boolean;
                        author: boolean;
                    };
                    announcementTone: App.Enums.AnnouncementTone;
                    announcementDisplay: App.Enums.AnnouncementDisplay;
                    announcementLinkUrl: string | null;
                    announcementStartsOn: string | null;
                    announcementEndsOn: string | null;
                    ga4Id: string | null;
                    gtmId: string | null;
                    metaPixelId: string | null;
                    chatProvider: string | null;
                    chatWidgetId: string | null;
                };
                export type SocialNetworkOptionData = {
                    network: App.Enums.SocialNetwork;
                    label: string;
                };
            }
            namespace System {
                export type AiModelData = {
                    id: string;
                    name: string;
                    promptPerMillion: number | null;
                    completionPerMillion: number | null;
                    supportsTools: boolean;
                    recommended: string | null;
                };
                export type AiModelListData = {
                    provider: App.Enums.AiProvider;
                    models: App.Data.Admin.System.AiModelData[];
                };
                export type AiProviderOptionData = {
                    value: App.Enums.AiProvider;
                    requiresKey: boolean;
                    requiresModel: boolean;
                    usesUrl: boolean;
                    usesRegion: boolean;
                    saved: boolean;
                    hasKey: boolean;
                    model: string | null;
                    url: string | null;
                    region: string | null;
                    listsModels: boolean;
                };
                export type AiSettingsData = {
                    provider: App.Enums.AiProvider | null;
                    model: string | null;
                    url: string | null;
                    region: string | null;
                    hasPanelKey: boolean;
                    hasPanelSettings: boolean;
                    environmentConfigured: boolean;
                    assistantEnabled: boolean;
                    providers: App.Data.Admin.System.AiProviderOptionData[];
                    canUpdate: boolean;
                };
                export type LaunchCheckData = {
                    key: App.Enums.LaunchCheck;
                    done: boolean;
                };
                export type PushSettingsData = {
                    readonly enabled: boolean;
                    readonly contactEmail: string | null;
                    readonly devices: number;
                    readonly canUpdate: boolean;
                };
                export type SiteLaunchData = {
                    comingSoon: boolean;
                    noindex: boolean;
                    maintenance: boolean;
                    maintenanceUntil: string | null;
                    checklist: App.Data.Admin.System.LaunchCheckData[];
                    testMailRecipient: string;
                    canUpdate: boolean;
                };
                export type SmsSettingsData = {
                    senderName: string | null;
                    hasToken: boolean;
                    live: boolean;
                    canUpdate: boolean;
                };
                export type TurnstileSettingsData = {
                    siteKey: string | null;
                    hasSecret: boolean;
                    enabled: boolean;
                    canUpdate: boolean;
                };
            }
            namespace Tags {
                export type TagEditorData = {
                    tag: App.Data.Admin.Tags.TagFormData;
                    locales: App.Data.Content.ContentLocalesData;
                    canDelete: boolean;
                    canUpdate: boolean;
                };
                export type TagFormData = {
                    id: number | null;
                    updatedAt: string | null;
                    slug: string;
                    name: Record<string, string>;
                };
                export type TagIndexData = {
                    items: App.Data.Admin.Tags.TagListItemData[];
                    canCreate: boolean;
                    canImport: boolean;
                };
                export type TagListItemData = {
                    id: number;
                    slug: string;
                    name: string;
                    articlesCount: number;
                };
            }
            namespace Themes {
                export type ContrastFailureData = {
                    mode: 'light' | 'dark';
                    front: string;
                    back: string;
                    ratio: number;
                    minimum: number;
                };
                export type ThemeAbilitiesData = {
                    update: boolean;
                    delete: boolean;
                    copy: boolean;
                };
                export type ThemeAdvancedData = {
                    overrides: {
                        light: Record<string, string>;
                        dark: Record<string, string>;
                    };
                    customCss: string;
                };
                export type ThemeAdvancedOptionsData = {
                    groups: { id: string; tokens: string[] }[];
                    colors: {
                        light: Record<string, string>;
                        dark: Record<string, string>;
                    };
                };
                export type ThemeBaseData = {
                    slug: string;
                    name: string;
                    colors: App.Data.Admin.Themes.ThemeColorsData;
                    effect: string | null;
                    layout: App.Enums.VisualDirection;
                };
                export type ThemeColorsData = {
                    primary: string;
                    background: string;
                    text: string;
                };
                export type ThemeDraftData = {
                    name: string | null;
                    settings: App.Data.Admin.Themes.ThemeSettingsData;
                    version: string | null;
                    advanced: App.Data.Admin.Themes.ThemeAdvancedData | null;
                };
                export type ThemeDraftPreviewData = {
                    css: string;
                    failures: App.Data.Admin.Themes.ContrastFailureData[];
                    colors?: {
                        light: Record<string, string>;
                        dark: Record<string, string>;
                    };
                };
                export type ThemeEditorData = {
                    theme: App.Data.Admin.Themes.ThemeFormData | null;
                    source: App.Data.Admin.Themes.ThemeSourceData | null;
                    draft: App.Data.Admin.Themes.ThemeDraftData | null;
                    base: App.Data.Admin.Themes.ThemeBaseData | null;
                    options: App.Data.Admin.Themes.ThemeOptionsData;
                    previewSlug: string;
                    can: App.Data.Admin.Themes.ThemeAbilitiesData;
                    advanced: App.Data.Admin.Themes.ThemeAdvancedOptionsData | null;
                };
                export type ThemeFontOptionData = {
                    value: App.Enums.ThemeFont;
                    label: string;
                };
                export type ThemeFormData = {
                    id: number;
                    slug: string;
                    name: string;
                    settings: App.Data.Admin.Themes.ThemeSettingsData;
                    version: string;
                    isActive: boolean;
                    hasReservedSettings: boolean;
                    advanced: App.Data.Admin.Themes.ThemeAdvancedData | null;
                };
                export type ThemeIndexAbilitiesData = {
                    create: boolean;
                    suggest: boolean;
                };
                export type ThemeIndexData = {
                    items: App.Data.Admin.Themes.ThemeRowData[];
                    can: App.Data.Admin.Themes.ThemeIndexAbilitiesData;
                };
                export type ThemeLayoutOptionData = {
                    value: App.Enums.VisualDirection;
                    setsHeadingFont: boolean;
                    setsBodyFont: boolean;
                    setsRadius: boolean;
                };
                export type ThemeOptionsData = {
                    fonts: App.Data.Admin.Themes.ThemeFontOptionData[];
                    radii: string[];
                    effects: string[];
                    layouts: App.Data.Admin.Themes.ThemeLayoutOptionData[];
                };
                export type ThemeRowData = {
                    id: number | null;
                    slug: string;
                    name: string;
                    baseName: string | null;
                    effect: string | null;
                    isActive: boolean;
                    isWorking: boolean;
                    hasReservedSettings: boolean;
                    can: App.Data.Admin.Themes.ThemeAbilitiesData;
                };
                export type ThemeSettingsData = {
                    primary: string | null;
                    background: string | null;
                    text: string | null;
                    layout: App.Enums.VisualDirection | null;
                    headingFont: App.Enums.ThemeFont | null;
                    bodyFont: App.Enums.ThemeFont | null;
                    radius: string | null;
                    effect: string | null;
                };
                export type ThemeSourceData = {
                    slug: string;
                    name: string;
                    settings: App.Data.Admin.Themes.ThemeSettingsData;
                    hasReservedSettings: boolean;
                    advanced: App.Data.Admin.Themes.ThemeAdvancedData | null;
                };
            }
            namespace Trash {
                export type TrashIndexData = {
                    items: App.Data.Admin.Trash.TrashItemData[];
                    retentionDays: number;
                };
                export type TrashItemData = {
                    type: App.Enums.TrashedContentType;
                    id: number;
                    title: string | null;
                    locales: string[];
                    deletedAt: string | null;
                    purgeAt: string | null;
                    canRestore: boolean;
                    canPurge: boolean;
                };
            }
            namespace Users {
                export type RoleOptionData = {
                    value: string;
                    label: string;
                };
                export type UserAbilitiesData = {
                    delete: boolean;
                    changeRole: boolean;
                };
                export type UserEditorData = {
                    user: App.Data.Admin.Users.UserFormData;
                    can: App.Data.Admin.Users.UserAbilitiesData;
                    roles: App.Data.Admin.Users.RoleOptionData[];
                };
                export type UserFormData = {
                    id: number | null;
                    updatedAt: string | null;
                    name: string;
                    email: string;
                    role: string | null;
                    emailVerified: boolean;
                    twoFactorEnabled: boolean;
                };
            }
        }
        namespace Booking {
            export type BookingPageData = {
                bookingUrl: string;
                providerHost: string;
            };
        }
        namespace ChangeLog {
            export type ChangeEntryData = {
                id: number;
                position: number;
                subjectType: string | null;
                subjectId: number;
                operation: App.Enums.ChangeOperation;
                title: string;
                changedFields: string[];
                undoneAt: string | null;
                pruned: boolean;
                editUrl: string | null;
                settingsChanges: {
                    field: string;
                    before: string | null;
                    after: string | null;
                }[];
            };
            export type ChangeSetData = {
                id: number;
                source: App.Enums.ChangeSetSource;
                status: App.Enums.ChangeSetStatus;
                summary: string | null;
                createdAt: string | null;
                undoneAt: string | null;
                entries: App.Data.ChangeLog.ChangeEntryData[];
                homeSections: {
                    id: number;
                    type: string;
                    enabled: boolean;
                }[];
            };
            export type PublishOutcomeData = {
                published: number[];
                conflicts: {
                    entryId: number;
                    fields: string[];
                }[];
                refused: {
                    entryId: number;
                    reason: string;
                }[];
                kept: number[];
            };
            export type UndoOutcomeData = {
                undone: number[];
                conflicts: {
                    entryId: number;
                    fields: string[];
                }[];
                refused: {
                    entryId: number;
                    reason: string;
                }[];
                undoSetId: number | null;
            };
        }
        namespace Comments {
            export type ArticleCommentsData = {
                items: App.Data.Comments.CommentData[];
                total: number;
                batches: number;
                hasMore: boolean;
                open: boolean;
                canPost: boolean;
                loginUrl: string | null;
                registerUrl: string | null;
                verifyUrl: string | null;
                storeUrl: string | null;
                participantsUrl: string | null;
            };
            export type CommentData = {
                id: number;
                authorName: string | null;
                body: string | null;
                createdAt: string;
                state: 'visible' | 'pending' | 'hidden' | 'deleted';
                deleteUrl: string | null;
                replies: App.Data.Comments.CommentData[];
                reactions: App.Data.Reactions.ReactionData | null;
            };
        }
        namespace Consent {
            export type ConsentData = {
                version: number;
                cookieName: string;
                lifetimeDays: number;
                categories: App.Enums.ConsentCategory[];
                granted: App.Enums.ConsentCategory[] | null;
                policyUrl: string | null;
                plausible: App.Data.Consent.PlausibleData | null;
                integrations: App.Data.Consent.MarketingIntegrationsData | null;
                title: string | null;
                description: string | null;
            };
            export type MarketingIntegrationsData = {
                ga4Id: string | null;
                gtmId: string | null;
                metaPixelId: string | null;
                chatProvider: string | null;
                chatWidgetId: string | null;
            };
            export type PlausibleData = {
                domain: string;
                scriptUrl: string;
            };
        }
        namespace Contact {
            export type ContactFormConfiguration = {
                order: Array<'name' | 'email' | 'questions' | 'message'>;
                rules: {
                    source: string;
                    value: string;
                    target: string;
                    selection: string;
                }[];
            };
            export type ContactFormData = {
                token: string;
                form: App.Data.Contact.PublicContactFormData | null;
            };
            export type PublicContactFieldData = {
                key: string;
                type: App.Enums.ContactFieldType;
                label: string;
                required: boolean;
                options: App.Data.Contact.PublicContactFieldOptionData[];
            };
            export type PublicContactFieldOptionData = {
                value: string;
                label: string;
            };
            export type PublicContactFormData = {
                key: string;
                title: string;
                fields: App.Data.Contact.PublicContactFieldData[];
                configuration: App.Data.Contact.ContactFormConfiguration | null;
            };
        }
        namespace Content {
            export type ArticleCtaData = {
                title: string;
                text: string;
                buttonLabel: string;
                url: string;
                magnet: App.Data.Content.LeadMagnetOfferData | null;
            };
            export type ArticleExtrasData = {
                readingMinutes: number | null;
                series: App.Data.Content.ArticleSeriesData | null;
                related: App.Data.Content.ArticleLinkData[];
                previous: App.Data.Content.ArticleLinkData | null;
                next: App.Data.Content.ArticleLinkData | null;
                headings: string[];
                cta: App.Data.Content.ArticleCtaData | null;
                updatedAt: string | null;
                showAuthor: boolean;
            };
            export type ArticleLinkData = {
                title: string;
                url: string;
                publishedAt: string | null;
            };
            export type ArticleSeriesData = {
                name: string;
                parts: App.Data.Content.ArticleSeriesPartData[];
            };
            export type ArticleSeriesPartData = {
                part: number;
                title: string;
                url: string;
                isCurrent: boolean;
            };
            export type ArticleSummaryData = {
                title: string;
                url: string;
                excerpt: string | null;
                publishedAt: string | null;
                cover: App.Data.Media.MediaImageData | null;
                coverAlt: string;
                tags: App.Data.Content.PublicTagData[];
                readingMinutes: number | null;
            };
            export type ComingSoonPageData = {
                contactEmail: string | null;
            };
            export type ContentLocaleData = {
                code: string;
                name: string;
                native: string;
                dir: 'ltr' | 'rtl';
            };
            export type ContentLocalesData = {
                available: App.Data.Content.ContentLocaleData[];
                default: string;
            };
            export type ContentPreviewData = {
                state: App.Enums.ContentPreviewState;
                publishAt: string | null;
                editUrl: string | null;
            };
            export type LeadMagnetOfferData = {
                slug: string;
                title: string;
                description: string;
                ctaLabel: string;
                coverUrl: string | null;
            };
            export type LeadMagnetPageData = {
                offer: App.Data.Content.LeadMagnetOfferData;
                canonical: string;
                locale: string;
                alternates: Record<string, string>;
                cover: App.Data.Media.MediaImageData | null;
                coverAlt: string;
                ogImage: string | null;
            };
            export type MaintenancePageData = {
                contactEmail: string | null;
                minutesLeft: number | null;
            };
            export type PublicArticleData = {
                title: string;
                excerpt: string | null;
                metaDescription: string | null;
                bodyHtml: string | null;
                bodyMarkdown: string | null;
                bodyMedia: Record<
                    number | string,
                    App.Data.Media.MediaImageData
                >;
                locale: string;
                publishedAt: string | null;
                updatedAt: string | null;
                cover: App.Data.Media.MediaImageData | null;
                coverAlt: string;
                listUrl: string;
                alternates: Record<string, string>;
                preview: App.Data.Content.ContentPreviewData | null;
                tags: App.Data.Content.PublicTagData[];
                comments: App.Data.Comments.ArticleCommentsData | null;
                extras: App.Data.Content.ArticleExtrasData;
                reactions: App.Data.Reactions.ReactionData | null;
                generatedImage: string | null;
                seoTitle: string | null;
                noindex: boolean;
                ogImage: string | null;
            };
            export type PublicArticleListData = {
                items: App.Data.Content.ArticleSummaryData[];
                pagination: App.Data.Listing.ListPaginationData;
                locale: string;
                listUrl: string;
                tags: App.Data.Content.PublicTagData[];
                activeTag: App.Data.Content.PublicTagData | null;
            };
            export type PublicPageData = {
                title: string;
                metaDescription: string | null;
                bodyHtml: string | null;
                bodyMarkdown: string | null;
                bodyMedia: Record<
                    number | string,
                    App.Data.Media.MediaImageData
                >;
                locale: string;
                publishedAt: string | null;
                alternates: Record<string, string>;
                preview: App.Data.Content.ContentPreviewData | null;
                layoutMode: string;
                sections: App.Data.Home.HomeSectionData[] | null;
                contactForm: App.Data.Contact.ContactFormData | null;
                seoTitle: string | null;
                noindex: boolean;
                ogImage: string | null;
            };
            export type PublicProjectData = {
                title: string;
                summary: string | null;
                bodyHtml: string | null;
                canonical: string;
                listUrl: string;
                locale: string;
                updatedAt: string | null;
                cover: App.Data.Media.MediaImageData | null;
                coverAlt: string;
                solution: string | null;
                outcome: string | null;
                seoTitle: string | null;
                seoDescription: string | null;
                noindex: boolean;
                ogImage: string | null;
                services: App.Data.Content.PublicRelatedLinkData[];
                contactUrl: string | null;
                previousProject: App.Data.Content.PublicProjectSummaryData | null;
                nextProject: App.Data.Content.PublicProjectSummaryData | null;
            };
            export type PublicProjectListData = {
                items: App.Data.Content.PublicProjectSummaryData[];
                pagination: App.Data.Listing.ListPaginationData;
                locale: string;
                contactUrl: string | null;
            };
            export type PublicProjectSummaryData = {
                title: string;
                summary: string | null;
                url: string;
                updatedAt: string | null;
                cover: App.Data.Media.MediaImageData | null;
                coverAlt: string;
            };
            export type PublicRelatedLinkData = {
                title: string;
                url: string;
            };
            export type PublicServiceData = {
                title: string;
                summary: string | null;
                bodyHtml: string | null;
                canonical: string;
                listUrl: string;
                locale: string;
                updatedAt: string | null;
                cover: App.Data.Media.MediaImageData | null;
                coverAlt: string;
                seoTitle: string | null;
                seoDescription: string | null;
                noindex: boolean;
                ogImage: string | null;
                contactUrl: string | null;
                projects: App.Data.Content.PublicRelatedLinkData[];
                endsWithAction: boolean;
            };
            export type PublicServiceListData = {
                items: App.Data.Content.PublicServiceSummaryData[];
                pagination: App.Data.Listing.ListPaginationData;
                locale: string;
                contactUrl: string | null;
            };
            export type PublicServiceSummaryData = {
                title: string;
                summary: string | null;
                url: string;
                updatedAt: string | null;
                cover: App.Data.Media.MediaImageData | null;
                coverAlt: string;
            };
            export type PublicTagData = {
                slug: string;
                name: string;
                url: string;
            };
            export type WelcomePageData = {
                contactForm: App.Data.Contact.ContactFormData;
                sections: App.Data.Home.HomeSectionData[];
                organizationJsonLd: Record<string, unknown>;
            };
        }
        namespace Errors {
            export type ErrorPageData = {
                status: 403 | 404 | 419 | 429 | 500 | 503;
            };
        }
        namespace Home {
            export type ContactContentData = {
                title: string;
                description: string | null;
                formKey: string | null;
                showSteps: boolean;
                steps: string[];
                showDetails: boolean;
            };
            export type CtaContentData = {
                title: string;
                description: string | null;
                primaryAction: App.Data.Home.HomeActionData | null;
                secondaryAction: App.Data.Home.HomeActionData | null;
            };
            export type FaqContentData = {
                title: string | null;
                description: string | null;
                limit: number | null;
            };
            export type FeatureItemData = {
                title: string;
                description: string;
                icon: App.Enums.HomeIcon | null;
            };
            export type FeaturesContentData = {
                items: App.Data.Home.FeatureItemData[];
                title: string | null;
                description: string | null;
            };
            export type HeroContentData = {
                title: string;
                eyebrow: string | null;
                description: string | null;
                primaryAction: App.Data.Home.HomeActionData | null;
                secondaryAction: App.Data.Home.HomeActionData | null;
                imageId: number | null;
                stats: App.Data.Home.HeroStatData[];
                variant: App.Enums.HeroVariant | null;
            };
            export type HeroStatData = {
                value: string;
                label: string;
            };
            export type HomeActionData = {
                label: string;
                target: App.Enums.HomeLinkTarget;
                pageId: number | null;
            };
            export type HomeCtaData = {
                title: string;
                description: string | null;
                primaryAction: App.Data.Home.HomeLinkData | null;
                secondaryAction: App.Data.Home.HomeLinkData | null;
            };
            export type HomeFaqData = {
                title: string | null;
                description: string | null;
                items: App.Data.Home.HomeFaqItemData[];
            };
            export type HomeFaqItemData = {
                id: number;
                question: string;
                answer: string;
            };
            export type HomeHeroData = {
                eyebrow: string | null;
                title: string;
                description: string | null;
                primaryAction: App.Data.Home.HomeLinkData | null;
                secondaryAction: App.Data.Home.HomeLinkData | null;
                image: App.Data.Media.MediaImageData | null;
                imageAlt: string;
                stats: App.Data.Home.HeroStatData[];
                variant: App.Enums.HeroVariant | null;
            };
            export type HomeLatestArticlesData = {
                title: string | null;
                items: App.Data.Content.ArticleSummaryData[];
                listUrl: string;
            };
            export type HomeLinkData = {
                label: string;
                url: string;
            };
            export type HomePortfolioData = {
                title: string | null;
                description: string | null;
                items: App.Data.Home.HomePortfolioItemData[];
            };
            export type HomePortfolioItemData = {
                title: string;
                category: string | null;
                description: string | null;
                image: App.Data.Media.MediaImageData | null;
                imageAlt: string;
                url: string | null;
                external: boolean;
            };
            export type HomePricingData = {
                title: string | null;
                description: string | null;
                items: App.Data.Home.HomePricingPlanData[];
                note: string | null;
                layout: App.Enums.PricingLayout;
            };
            export type HomePricingPlanData = {
                name: string;
                priceMinor: number | null;
                currency: string;
                priceFrom: boolean;
                period: string | null;
                description: string | null;
                features: string[];
                highlighted: boolean;
                action: App.Data.Home.HomeLinkData | null;
                serviceUrl: string | null;
            };
            export type HomeSectionData = {
                id: number;
                anchor: App.Enums.HomeSectionAnchor;
            } & (
                | { type: 'hero'; content: App.Data.Home.HomeHeroData }
                | {
                      type: 'features';
                      content: App.Data.Home.FeaturesContentData;
                  }
                | { type: 'faq'; content: App.Data.Home.HomeFaqData }
                | {
                      type: 'testimonials';
                      content: App.Data.Home.TestimonialsContentData;
                  }
                | {
                      type: 'latest_articles';
                      content: App.Data.Home.HomeLatestArticlesData;
                  }
                | { type: 'contact'; content: App.Data.Home.ContactContentData }
                | { type: 'cta'; content: App.Data.Home.HomeCtaData }
                | {
                      type: 'portfolio';
                      content: App.Data.Home.HomePortfolioData;
                  }
                | { type: 'team'; content: App.Data.Home.HomeTeamData }
                | { type: 'pricing'; content: App.Data.Home.HomePricingData }
                | { type: 'services'; content: App.Data.Home.HomeServicesData }
                | { type: 'switcher'; content: App.Data.Home.HomeSwitcherData }
            );
            export type HomeServicesData = {
                items: App.Data.Content.PublicServiceSummaryData[];
                title: string | null;
                description: string | null;
                listUrl: string;
            };
            export type HomeSwitcherData = {
                items: App.Data.Home.HomeSwitcherItemData[];
                title: string | null;
                description: string | null;
            };
            export type HomeSwitcherItemData = {
                label: string;
                title: string;
                text: string;
                image: App.Data.Media.MediaImageData | null;
                imageAlt: string;
                action: App.Data.Home.HomeLinkData | null;
            };
            export type HomeTeamData = {
                title: string | null;
                description: string | null;
                items: App.Data.Home.HomeTeamMemberData[];
            };
            export type HomeTeamMemberData = {
                name: string;
                role: string;
                bio: string | null;
                photo: App.Data.Media.MediaImageData | null;
                photoAlt: string;
                skills: string[];
            };
            export type LatestArticlesContentData = {
                limit: number;
                title: string | null;
            };
            export type PortfolioContentData = {
                items: App.Data.Home.PortfolioItemData[];
                title: string | null;
                description: string | null;
                projectIds: number[];
            };
            export type PortfolioItemData = {
                title: string;
                category: string | null;
                description: string | null;
                imageId: number | null;
                url: string | null;
            };
            export type PricingContentData = {
                items: App.Data.Home.PricingPlanData[];
                title: string | null;
                description: string | null;
                note: string | null;
                layout: App.Enums.PricingLayout;
            };
            export type PricingPlanData = {
                name: string;
                priceMinor: number | null;
                currency: string;
                priceFrom: boolean;
                period: string | null;
                description: string | null;
                features: string[];
                highlighted: boolean;
                action: App.Data.Home.HomeActionData | null;
                serviceId: number | null;
            };
            export type ServicesContentData = {
                title: string | null;
                description: string | null;
                limit: number | null;
            };
            export type SwitcherContentData = {
                items: App.Data.Home.SwitcherItemData[];
                title: string | null;
                description: string | null;
            };
            export type SwitcherItemData = {
                label: string;
                title: string;
                text: string;
                imageId: number | null;
                action: App.Data.Home.HomeActionData | null;
            };
            export type TeamContentData = {
                items: App.Data.Home.TeamMemberData[];
                title: string | null;
                description: string | null;
            };
            export type TeamMemberData = {
                name: string;
                role: string;
                bio: string | null;
                photoId: number | null;
                skills: string[];
            };
            export type TestimonialItemData = {
                author: string;
                quote: string;
                role: string | null;
            };
            export type TestimonialsContentData = {
                items: App.Data.Home.TestimonialItemData[];
                title: string | null;
                stats: App.Data.Home.HeroStatData[];
            };
        }
        namespace Listing {
            export type ListPaginationData = {
                page: number;
                totalPages: number;
                total: number;
                perPage: number;
            };
            export type RecordOptionData = {
                id: number;
                label: string;
            };
            export type RelatedRecordData = {
                id: number;
                label: string;
                url: string;
            };
            export type RelatedRecordsData = {
                relation: string;
                total: number;
                items: App.Data.Listing.RelatedRecordData[];
                listUrl: string;
            };
        }
        namespace Media {
            export type MediaImageData = {
                sources: App.Data.Media.MediaImageSourceData[];
                src: string;
                srcset: string;
                width: number;
                height: number;
            };
            export type MediaImageSourceData = {
                type: string;
                srcset: string;
            };
        }
        namespace Navigation {
            export type MenuItemInputData = {
                parentId: number | null;
                type: App.Enums.MenuItemType;
                pageId: number | null;
                articleId: number | null;
                anchor: string | null;
                url: string | null;
                label: string | null;
                openInNewTab: boolean;
            };
            export type NavigationData = {
                header: App.Data.Navigation.NavigationItemData[];
                footer: App.Data.Navigation.NavigationItemData[];
            };
            export type NavigationItemData = {
                id: number;
                label: string;
                href?: string;
                kind: 'internal' | 'anchor' | 'external' | 'group';
                newTab: boolean;
                children: App.Data.Navigation.NavigationItemData[];
                legal?: boolean;
            };
        }
        namespace Reactions {
            export type ReactionData = {
                likes: number;
                dislikes: number;
                mine: -1 | 0 | 1;
                url: string | null;
                signInUrl: string | null;
            };
        }
        namespace Search {
            export type PublicSearchPageData = {
                query: string;
                results: App.Data.Search.PublicSearchResultData[];
                tooShort: boolean;
                locale: string;
            };
            export type PublicSearchResultData = {
                type: App.Enums.SearchResultType;
                title: string;
                url: string;
                excerpt: string | null;
            };
            export type PublicSearchSuggestionsData = {
                query: string;
                results: App.Data.Search.PublicSearchResultData[];
            };
        }
        namespace Seo {
            export type SeoDefaultsData = {
                siteName: string;
                canonical: string;
                defaultImage: string | null;
                defaultTitle: string;
                defaultDescription: string | null;
                organization: App.Data.Seo.SeoOrganizationData;
                noindex: boolean;
                feedUrl: string | null;
            };
            export type SeoOrganizationData = {
                name: string;
                url: string;
                logo: string | null;
            };
        }
        namespace Settings {
            export type ApiTokenData = {
                id: number;
                name: string;
                canPublish: boolean;
                createdAt: string | null;
                lastUsedAt: string | null;
                expiresAt: string | null;
            };
            export type ApiTokensPageData = {
                tokens: App.Data.Settings.ApiTokenData[];
                canIssue: boolean;
                canPublish: boolean;
                endpoint: string;
            };
            export type OpeningHoursDayData = {
                day: App.Enums.Weekday;
                opens: string | null;
                closes: string | null;
            };
            export type SiteAnnouncementData = {
                message: string;
                tone: App.Enums.AnnouncementTone;
                linkUrl: string | null;
                linkLabel: string | null;
                display: App.Enums.AnnouncementDisplay;
            };
            export type SiteContactData = {
                email: string | null;
                phone: string | null;
                address: string | null;
                taxId: string | null;
                mapUrl: string | null;
                openingHours: App.Data.Settings.OpeningHoursDayData[] | null;
                mapLatitude: number | null;
                mapLongitude: number | null;
            };
            export type SiteSettingsData = {
                name: string;
                isCustomized: boolean;
                logo: App.Data.Media.MediaImageData | null;
                tagline: string | null;
                footerText: string | null;
                contact: App.Data.Settings.SiteContactData;
                social: App.Data.Settings.SiteSocialLinkData[];
                announcement: App.Data.Settings.SiteAnnouncementData | null;
                showLoginLink: boolean;
                stickyHeader: boolean;
            };
            export type SiteSocialLinkData = {
                network: App.Enums.SocialNetwork;
                label: string;
                url: string;
            };
        }
    }
    namespace Enums {
        export type AiProvider =
            | 'anthropic'
            | 'openai'
            | 'gemini'
            | 'openrouter'
            | 'mistral'
            | 'deepseek'
            | 'groq'
            | 'xai'
            | 'cohere'
            | 'bedrock'
            | 'azure'
            | 'ollama'
            | 'openai-compatible';
        export type AnnouncementDisplay = 'bar' | 'popup';
        export type AnnouncementTone = 'info' | 'warning';
        export type ApiAbility = 'articles:write' | 'articles:publish';
        export type AssistantFeature =
            | 'seo_meta'
            | 'media_alt_text'
            | 'translation'
            | 'text_rewrite'
            | 'message_classification'
            | 'faq_generator'
            | 'reply_draft'
            | 'theme'
            | 'chat';
        export type AuditAction =
            | 'page.created'
            | 'page.updated'
            | 'page.published'
            | 'page.unpublished'
            | 'page.deleted'
            | 'page.restored'
            | 'page.purged'
            | 'page.duplicated'
            | 'page.revision_restored'
            | 'page.preview_shared'
            | 'article.created'
            | 'article.updated'
            | 'article.published'
            | 'article.unpublished'
            | 'article.deleted'
            | 'article.restored'
            | 'article.purged'
            | 'article.duplicated'
            | 'article.revision_restored'
            | 'article.preview_shared'
            | 'api_token.issued'
            | 'api_token.revoked'
            | 'user.created'
            | 'user.updated'
            | 'user.role_changed'
            | 'user.permission_changed'
            | 'user.deleted'
            | 'role.created'
            | 'role.updated'
            | 'role.deleted'
            | 'theme.created'
            | 'theme.updated'
            | 'theme.deleted'
            | 'media.uploaded'
            | 'media.cleaned'
            | 'media.rejected'
            | 'media.updated'
            | 'media.deleted'
            | 'resource.exported'
            | 'resource.imported'
            | 'resource.duplicated'
            | 'site_settings.updated'
            | 'navigation.item_created'
            | 'navigation.item_updated'
            | 'navigation.item_deleted'
            | 'navigation.reordered'
            | 'home_section.updated'
            | 'home_section.toggled'
            | 'home_section.reordered'
            | 'contact_form.created'
            | 'contact_form.updated'
            | 'contact_form.deleted'
            | 'article_series.created'
            | 'article_series.updated'
            | 'article_series.deleted'
            | 'lead_magnet.created'
            | 'lead_magnet.updated'
            | 'lead_magnet.deleted'
            | 'article_cta.created'
            | 'article_cta.updated'
            | 'article_cta.deleted'
            | 'tag.created'
            | 'tag.updated'
            | 'tag.deleted'
            | 'redirect.created'
            | 'redirect.updated'
            | 'redirect.deleted'
            | 'service.created'
            | 'service.updated'
            | 'service.deleted'
            | 'faq.created'
            | 'faq.updated'
            | 'faq.deleted'
            | 'faq.duplicated'
            | 'faq.reordered'
            | 'assistant.suggested'
            | 'ai_settings.updated'
            | 'turnstile_settings.updated'
            | 'push_settings.updated'
            | 'sms_settings.updated'
            | 'search_console.updated'
            | 'newsletter.settings_updated'
            | 'newsletter.subscriber_deleted'
            | 'newsletter.sent'
            | 'content_block.created'
            | 'content_block.updated'
            | 'content_block.deleted'
            | 'content.revision_restored'
            | 'change_set.undone'
            | 'change_set.published'
            | 'change_set.discarded'
            | 'comment.approved'
            | 'comment.hidden'
            | 'comment.deleted';
        export type ChangeOperation = 'create' | 'update';
        export type ChangeSetSource = 'assistant' | 'undo';
        export type ChangeSetStatus = 'open' | 'published' | 'discarded';
        export type ChatRunStatus = 'queued' | 'running' | 'done' | 'failed';
        export type CommentStatus = 'pending' | 'approved' | 'hidden';
        export type ConsentCategory = 'analytics' | 'marketing';
        export type ContactFieldType =
            | 'text'
            | 'textarea'
            | 'select'
            | 'checkbox'
            | 'date';
        export type ContactMessageCategory =
            | 'lead'
            | 'question'
            | 'spam'
            | 'other';
        export type ContactMessageStatus = 'pending' | 'sent' | 'failed';
        export type ContactWebhookStatus = 'pending' | 'delivered' | 'failed';
        export type ContentFormat = 'tiptap' | 'markdown';
        export type ContentIssueType =
            | 'broken_link'
            | 'empty_content'
            | 'missing_description'
            | 'duplicate_title'
            | 'missing_alt_text'
            | 'missing_media';
        export type ContentPreviewState = 'draft' | 'scheduled' | 'published';
        export type DashboardWidget =
            | 'attention'
            | 'kpis'
            | 'messages_chart'
            | 'publishing_chart'
            | 'pipeline'
            | 'top_tags'
            | 'not_found'
            | 'activity';
        export type HealthCheckStatus = 'ok' | 'fail' | 'skipped';
        export type HealthStatus = 'ok' | 'degraded' | 'fail';
        export type HeroVariant =
            | 'split'
            | 'overlay'
            | 'portrait'
            | 'image-left'
            | 'text';
        export type HomeIcon =
            | 'palette'
            | 'lock'
            | 'zap'
            | 'accessibility'
            | 'shield-check'
            | 'rocket'
            | 'sparkles'
            | 'globe';
        export type HomeLinkTarget =
            | 'contact'
            | 'portfolio'
            | 'articles'
            | 'services'
            | 'projects'
            | 'login'
            | 'register'
            | 'page'
            | 'booking';
        export type HomeSectionAnchor =
            | 'hero'
            | 'features'
            | 'faq'
            | 'testimonials'
            | 'latest-articles'
            | 'contact'
            | 'cta'
            | 'portfolio'
            | 'team'
            | 'pricing'
            | 'services'
            | 'switcher';
        export type HomeSectionType =
            | 'hero'
            | 'services'
            | 'features'
            | 'portfolio'
            | 'team'
            | 'pricing'
            | 'testimonials'
            | 'latest_articles'
            | 'faq'
            | 'contact'
            | 'cta'
            | 'switcher';
        export type LaunchCheck =
            | 'admin_two_factor'
            | 'test_mail'
            | 'search_console'
            | 'analytics'
            | 'legal_pages';
        export type LeadChannel =
            | 'campaign'
            | 'search'
            | 'social'
            | 'referral'
            | 'direct';
        export type LeadReminderDelay = 0 | 24 | 48 | 72;
        export type LeadStatus = 'new' | 'in_progress' | 'replied' | 'archived';
        export type MaintenanceDuration =
            | 'unknown'
            | '15'
            | '30'
            | '60'
            | '120'
            | '240'
            | '1440';
        export type MediaStatus = 'quarantine' | 'clean' | 'rejected';
        export type MenuItemType =
            | 'page'
            | 'article'
            | 'article_index'
            | 'service_index'
            | 'project_index'
            | 'anchor'
            | 'external'
            | 'group';
        export type MenuLocation = 'header' | 'footer';
        export type Module =
            | 'faq'
            | 'comments'
            | 'reactions'
            | 'newsletter'
            | 'lead_magnets'
            | 'search'
            | 'article_api'
            | 'social_login';
        export type NewsletterDelivery = 'app' | 'ses';
        export type NewsletterStatus =
            | 'pending'
            | 'active'
            | 'unsubscribed'
            | 'bounced'
            | 'complained';
        export type PanelNotificationKind =
            | 'contactReceived'
            | 'contactFailed'
            | 'contactUnanswered'
            | 'commentPending'
            | 'mediaRejected';
        export type Permission =
            | 'panel.access'
            | 'horizon.view'
            | 'pages.view_any'
            | 'pages.view'
            | 'pages.create'
            | 'pages.update'
            | 'pages.preview'
            | 'pages.publish'
            | 'pages.delete'
            | 'pages.view_trashed'
            | 'pages.restore'
            | 'pages.force_delete'
            | 'articles.view_any'
            | 'articles.view'
            | 'articles.create'
            | 'articles.update'
            | 'articles.preview'
            | 'articles.publish'
            | 'articles.delete'
            | 'articles.view_trashed'
            | 'articles.restore'
            | 'articles.force_delete'
            | 'faqs.view_any'
            | 'faqs.view'
            | 'faqs.create'
            | 'faqs.update'
            | 'faqs.delete'
            | 'faqs.import'
            | 'tags.view_any'
            | 'tags.view'
            | 'tags.create'
            | 'tags.update'
            | 'tags.delete'
            | 'tags.import'
            | 'menu_items.view_any'
            | 'menu_items.view'
            | 'menu_items.create'
            | 'menu_items.update'
            | 'menu_items.reorder'
            | 'menu_items.delete'
            | 'home_sections.view_any'
            | 'home_sections.view'
            | 'home_sections.update'
            | 'home_sections.reorder'
            | 'media_assets.view_any'
            | 'media_assets.view'
            | 'media_assets.create'
            | 'media_assets.update'
            | 'media_assets.delete'
            | 'contact_messages.view_any'
            | 'contact_messages.view'
            | 'contact_messages.update'
            | 'contact_messages.retry'
            | 'contact_messages.delete'
            | 'contact_messages.export'
            | 'contact_forms.view_any'
            | 'contact_forms.create'
            | 'contact_forms.update'
            | 'contact_forms.delete'
            | 'site_settings.view'
            | 'site_settings.update'
            | 'projects.view_any'
            | 'projects.create'
            | 'projects.update'
            | 'projects.delete'
            | 'services.view_any'
            | 'services.create'
            | 'services.update'
            | 'services.delete'
            | 'redirects.view_any'
            | 'redirects.create'
            | 'redirects.update'
            | 'redirects.delete'
            | 'redirects.import'
            | 'comments.view_any'
            | 'comments.moderate'
            | 'comments.delete'
            | 'newsletter.view_any'
            | 'newsletter.delete'
            | 'newsletter.export'
            | 'newsletter.update'
            | 'newsletter.send'
            | 'audit_logs.view_any'
            | 'users.view_any'
            | 'users.create'
            | 'users.update'
            | 'users.delete'
            | 'roles.manage'
            | 'themes.advanced';
        export type PricingLayout = 'cards' | 'list';
        export type PublicationStatus = 'draft' | 'published';
        export type ReactionTarget = 'article' | 'comment';
        export type RedirectCoverageResult =
            | 'missing'
            | 'activity_mismatch'
            | 'status_mismatch'
            | 'target_mismatch'
            | 'ok';
        export type RedirectStatus = 301 | 302;
        export type RoleReadOnlyReason =
            | 'built_in'
            | 'own'
            | 'broader'
            | 'stronger_account';
        export type SearchReportError =
            | 'credentials'
            | 'access'
            | 'unavailable';
        export type SearchResultType =
            | 'page'
            | 'article'
            | 'project'
            | 'service';
        export type SecurityEventType =
            | 'admin.created'
            | 'admin.role_changed'
            | 'admin.mfa_disabled'
            | 'role.privileges_changed'
            | 'backup.failed'
            | 'backup.stale';
        export type SeoAuditStatus = 'running' | 'finished' | 'failed';
        export type SesRegion =
            | 'eu-central-1'
            | 'eu-west-1'
            | 'eu-west-2'
            | 'eu-west-3'
            | 'eu-north-1'
            | 'eu-south-1'
            | 'us-east-1'
            | 'us-east-2'
            | 'us-west-2';
        export type SocialLoginOutcome =
            | 'logged_in'
            | 'linked'
            | 'created'
            | 'needs_password_login'
            | 'registration_closed'
            | 'rejected';
        export type SocialNetwork =
            | 'facebook'
            | 'instagram'
            | 'linkedin'
            | 'x'
            | 'youtube'
            | 'tiktok'
            | 'github';
        export type SocialProvider = 'google' | 'github';
        export type TextRewriteMode =
            | 'shorten'
            | 'simplify'
            | 'fix'
            | 'tone_formal'
            | 'tone_casual';
        export type ThemeFont =
            | 'inter'
            | 'space-grotesk'
            | 'fraunces'
            | 'barlow-condensed'
            | 'ibm-plex-sans'
            | 'manrope';
        export type ThemePreference = 'light' | 'dark' | 'system';
        export type TrashedContentType = 'pages' | 'articles';
        export type UserRole = 'admin' | 'editor' | 'viewer';
        export type VisualDirection =
            | 'default'
            | 'clinic'
            | 'editorial'
            | 'industrial'
            | 'professional';
        export type Weekday =
            | 'monday'
            | 'tuesday'
            | 'wednesday'
            | 'thursday'
            | 'friday'
            | 'saturday'
            | 'sunday';
    }
}
declare namespace Illuminate {
    export type CursorPaginator<TKey, TValue> = {
        data: TKey extends string ? Record<TKey, TValue> : TValue[];
        links: {
            url: string | null;
            label: string;
            active: boolean;
        }[];
        meta: {
            path: string;
            per_page: number;
            next_cursor: string | null;
            next_page_url: string | null;
            prev_cursor: string | null;
            prev_page_url: string | null;
        };
    };
    export type CursorPaginatorInterface<TKey, TValue> =
        Illuminate.CursorPaginator<TKey, TValue>;
    export type LengthAwarePaginator<TKey, TValue> = {
        data: TKey extends string ? Record<TKey, TValue> : TValue[];
        links: {
            url: string | null;
            label: string;
            active: boolean;
        }[];
        meta: {
            total: number;
            current_page: number;
            first_page_url: string;
            from: number | null;
            last_page: number;
            last_page_url: string;
            next_page_url: string | null;
            path: string;
            per_page: number;
            prev_page_url: string | null;
            to: number | null;
        };
    };
    export type LengthAwarePaginatorInterface<TKey, TValue> =
        Illuminate.LengthAwarePaginator<TKey, TValue>;
}
declare namespace Spatie {
    namespace LaravelData {
        export type CursorPaginatedDataCollection<TKey, TValue> =
            Illuminate.CursorPaginator<TKey, TValue>;
        export type PaginatedDataCollection<TKey, TValue> =
            Illuminate.LengthAwarePaginator<TKey, TValue>;
    }
}
