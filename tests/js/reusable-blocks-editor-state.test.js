import {
	createFailedSourceState,
	deriveSourceState,
	diffGroupSettings,
	mergePendingLocalSettings,
	nextLinkedSource,
	shouldHydrateSource,
	shouldSaveOverrides,
} from '../../features/reusable-blocks/src/js/editor/state';
import { GROUP_SETTING_KEYS } from '../../features/reusable-blocks/src/js/editor/overrides';
import metadata from '../../features/reusable-blocks/blocks/reusable-block/block.json';

describe( 'reusable block editor state', () => {
	const paragraph = ( content, clientId = content ) => ( {
		name: 'core/paragraph',
		clientId,
		attributes: { content },
		innerBlocks: [],
	} );

	it( 'flattens a sole Group into its settings and inner preview blocks', () => {
		const child = paragraph( 'Inside group', 'child' );
		const sourceGroup = {
			name: 'core/group',
			clientId: 'group',
			attributes: {
				tagName: 'section',
				align: 'wide',
				layout: { type: 'constrained' },
			},
			innerBlocks: [ child ],
		};
		const savedOverrides = {
			align: 'full',
			style: { spacing: { padding: { top: '20px' } } },
		};

		expect( deriveSourceState( [ sourceGroup ], savedOverrides ) ).toEqual(
			{
				baseSettings: sourceGroup.attributes,
				effectiveSettings: {
					...sourceGroup.attributes,
					align: 'full',
					style: { spacing: { padding: { top: '20px' } } },
				},
				previewBlocks: sourceGroup.innerBlocks,
				isSingleGroup: true,
			}
		);
	} );

	it( 'flattens sole Columns while retaining its container behavior', () => {
		const child = {
			name: 'core/column',
			clientId: 'column',
			attributes: {},
			innerBlocks: [ paragraph( 'Inside column', 'inside-column' ) ],
		};
		const sourceColumns = {
			name: 'core/columns',
			clientId: 'columns',
			attributes: {
				align: 'wide',
				verticalAlignment: 'center',
				isStackedOnMobile: false,
			},
			innerBlocks: [ child ],
		};

		expect(
			deriveSourceState( [ sourceColumns ], { align: 'full' } )
		).toMatchObject( {
			baseSettings: {
				align: 'wide',
				layout: { type: 'flex', flexWrap: 'nowrap' },
			},
			effectiveSettings: {
				align: 'full',
				layout: { type: 'flex', flexWrap: 'nowrap' },
			},
			previewBlocks: sourceColumns.innerBlocks,
			isFlattenedContainer: true,
			containerClassName: 'wp-block-columns',
			sourceContainerAttributes: sourceColumns.attributes,
			sourceContainerClassName:
				'wp-block-columns are-vertically-aligned-center is-not-stacked-on-mobile',
		} );
	} );

	it( 'keeps a serialized Columns layout instead of applying the default', () => {
		const layout = {
			type: 'grid',
			columnCount: 3,
		};
		const state = deriveSourceState( [
			{
				name: 'core/columns',
				attributes: { layout },
				innerBlocks: [],
			},
		] );

		expect( state.baseSettings.layout ).toEqual( layout );
		expect( state.effectiveSettings.layout ).toEqual( layout );
	} );

	it( 'wraps a sole Column rather than flattening it as Columns', () => {
		const sourceColumn = {
			name: 'core/column',
			clientId: 'column',
			attributes: { verticalAlignment: 'center' },
			innerBlocks: [ paragraph( 'Inside column', 'inside-column' ) ],
		};

		expect( deriveSourceState( [ sourceColumn ], {} ) ).toEqual( {
			baseSettings: {},
			effectiveSettings: {},
			previewBlocks: [ sourceColumn ],
			isSingleGroup: false,
		} );
	} );

	it( 'keeps other cleaned roots as preview children of a default Group', () => {
		const first = paragraph( 'First root', 'first' );
		const second = paragraph( 'Second root', 'second' );
		const empty = paragraph( '&nbsp;', 'empty' );

		expect(
			deriveSourceState( [ first, second, empty ], {
				align: 'wide',
			} )
		).toEqual( {
			baseSettings: {},
			effectiveSettings: { align: 'wide' },
			previewBlocks: [ first, second ],
			isSingleGroup: false,
		} );
	} );

	it( 'does not save overrides during initial hydration', () => {
		const savedOverrides = {
			align: 'full',
			style: { color: { text: '#123456' } },
		};
		const state = deriveSourceState(
			[
				{
					name: 'core/group',
					attributes: {
						tagName: 'div',
						align: 'wide',
						style: { color: { text: '#000000' } },
					},
					innerBlocks: [],
				},
			],
			savedOverrides
		);
		const nextOverrides = diffGroupSettings(
			state.effectiveSettings,
			state.baseSettings
		);

		expect( nextOverrides ).toEqual( savedOverrides );
		expect( shouldSaveOverrides( nextOverrides, savedOverrides ) ).toBe(
			false
		);
	} );

	it( 'keeps a deletion marker when hydration exposes a metadata default', () => {
		const savedOverrides = { tagName: null };
		const state = deriveSourceState(
			[
				{
					name: 'core/group',
					attributes: { tagName: 'section' },
					innerBlocks: [],
				},
			],
			savedOverrides
		);
		const localSettings = {
			tagName: metadata.attributes.tagName.default,
			...state.effectiveSettings,
		};
		const nextOverrides = diffGroupSettings(
			localSettings,
			state.baseSettings,
			savedOverrides
		);

		expect( state.effectiveSettings ).toEqual( {} );
		expect( nextOverrides ).toEqual( savedOverrides );
		expect( shouldSaveOverrides( nextOverrides, savedOverrides ) ).toBe(
			false
		);
	} );

	it( 'diffs every Group setting and emits deletion markers', () => {
		const base = {
			tagName: 'section',
			className: 'source-class',
			ariaLabel: 'Source label',
			anchor: 'source-anchor',
		};
		const current = {
			tagName: 'article',
			className: 'instance-class',
			anchor: 'source-anchor',
			content: 'must never persist',
		};

		expect( diffGroupSettings( current, base ) ).toEqual( {
			tagName: 'article',
			className: 'instance-class',
			ariaLabel: null,
		} );
	} );

	it( 'clears overrides when the linked reference changes', () => {
		expect( nextLinkedSource( 42 ) ).toEqual( {
			ref: 42,
			overrides: undefined,
		} );
	} );

	it( 'reapplies saved overrides when the same source reloads with a new base', () => {
		const savedOverrides = {
			style: { spacing: { padding: { top: '30px' } } },
		};
		const firstLoad = deriveSourceState(
			[
				{
					name: 'core/group',
					attributes: {
						tagName: 'div',
						align: 'wide',
						style: {
							spacing: { padding: { bottom: '10px' } },
						},
					},
					innerBlocks: [],
				},
			],
			savedOverrides
		);
		const reloaded = deriveSourceState(
			[
				{
					name: 'core/group',
					attributes: {
						tagName: 'div',
						align: 'full',
						style: {
							spacing: { padding: { bottom: '20px' } },
						},
					},
					innerBlocks: [],
				},
			],
			savedOverrides
		);

		expect( firstLoad.effectiveSettings.align ).toBe( 'wide' );
		expect(
			shouldHydrateSource(
				'91:2026-07-26T10:00:00',
				'91:2026-07-26T10:05:00',
				true
			)
		).toBe( true );
		expect( reloaded.effectiveSettings ).toEqual( {
			tagName: 'div',
			align: 'full',
			style: {
				spacing: {
					padding: { bottom: '20px', top: '30px' },
				},
			},
		} );
	} );

	it( 'preserves local settings changed while the initial source load is pending', () => {
		const requestStart = { tagName: 'div' };
		const currentLocalSettings = {
			tagName: 'div',
			align: 'full',
			className: 'changed-while-loading',
		};
		const loaded = deriveSourceState( [
			{
				name: 'core/group',
				attributes: {
					tagName: 'div',
					align: 'wide',
					className: 'source-class',
				},
				innerBlocks: [],
			},
		] );
		const pending = mergePendingLocalSettings(
			loaded.effectiveSettings,
			requestStart,
			currentLocalSettings
		);

		expect( pending ).toEqual( {
			effectiveSettings: {
				tagName: 'div',
				align: 'full',
				className: 'changed-while-loading',
			},
			pendingChanges: {
				align: 'full',
				className: 'changed-while-loading',
			},
		} );
		expect(
			diffGroupSettings( pending.effectiveSettings, loaded.baseSettings )
		).toEqual( {
			align: 'full',
			className: 'changed-while-loading',
		} );
	} );

	it( 'merges only settings changed during a reload onto the refreshed source', () => {
		const requestStart = {
			tagName: 'div',
			align: 'wide',
			textColor: 'old-source',
			style: { spacing: { padding: { top: '10px' } } },
		};
		const currentLocalSettings = {
			...requestStart,
			align: 'full',
			style: {},
		};
		const refreshed = deriveSourceState( [
			{
				name: 'core/group',
				attributes: {
					tagName: 'div',
					align: 'wide',
					textColor: 'new-source',
					backgroundColor: 'new-background',
					style: {
						spacing: { padding: { top: '20px' } },
					},
				},
				innerBlocks: [],
			},
		] );
		const pending = mergePendingLocalSettings(
			refreshed.effectiveSettings,
			requestStart,
			currentLocalSettings
		);

		expect( pending.pendingChanges ).toEqual( {
			align: 'full',
			style: {
				spacing: null,
			},
		} );
		expect( pending.effectiveSettings ).toEqual( {
			tagName: 'div',
			align: 'full',
			textColor: 'new-source',
			backgroundColor: 'new-background',
			style: {},
		} );
	} );

	it( 'clears temporary state on failure and rehydrates on recovery', () => {
		const savedOverrides = {
			align: 'full',
			className: 'instance-class',
		};
		const failed = createFailedSourceState( savedOverrides );

		expect( failed ).toEqual( {
			baseSettings: {},
			effectiveSettings: {},
			previewBlocks: [],
			isSingleGroup: false,
			savedOverrides,
		} );

		const recovered = deriveSourceState(
			[
				{
					name: 'core/group',
					attributes: { tagName: 'article', align: 'wide' },
					innerBlocks: [ paragraph( 'Recovered', 'recovered' ) ],
				},
			],
			failed.savedOverrides
		);

		expect( recovered.effectiveSettings ).toEqual( {
			tagName: 'article',
			align: 'full',
			className: 'instance-class',
		} );
		expect( recovered.previewBlocks ).toHaveLength( 1 );
	} );

	it( 'declares every effective Group setting as local editor state', () => {
		expect( GROUP_SETTING_KEYS ).toHaveLength( 13 );
		GROUP_SETTING_KEYS.forEach( ( key ) => {
			expect( metadata.attributes[ key ].role ).toBe( 'local' );
		} );
		expect( metadata.attributes.tagName.enum ).toEqual( [
			'div',
			'header',
			'main',
			'section',
			'article',
			'aside',
			'footer',
		] );
		expect( metadata.supports.align ).toEqual( [ 'wide', 'full' ] );
	} );
} );
