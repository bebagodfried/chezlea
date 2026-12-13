import React, { useState } from 'react';
import { Image, StyleSheet, Text, View, type StyleProp, type ViewStyle } from 'react-native';
import { useActiveAuth } from '../auth/AuthProvider';
import { colors, fontSize, radius, spacing } from '../theme';

/**
 * Article photos are protected by the API. React Native can attach the bearer
 * header to an Image request, so the photo is fetched lazily by the virtualized
 * list without exposing it through a public URL.
 */
export function ArticlePhoto({
  articleId,
  hasImage,
  size = 56,
  style,
}: {
  articleId: number;
  hasImage: boolean;
  size?: number;
  style?: StyleProp<ViewStyle>;
}) {
  const { client, tokens } = useActiveAuth();
  const [failed, setFailed] = useState(false);
  const showImage = hasImage && !failed;

  return (
    <View
      style={[
        styles.frame,
        { width: size, height: size, borderRadius: radius.md },
        style,
      ]}
    >
      {showImage ? (
        <Image
          source={{
            uri: `${client.baseUrl}/api/v1/articles/${articleId}/photo`,
            headers: { Authorization: `Bearer ${tokens.access_token}` },
          }}
          style={{ width: size, height: size }}
          resizeMode="cover"
          onError={() => setFailed(true)}
          accessibilityLabel="Photo de l’article"
        />
      ) : (
        <Text style={styles.placeholder} accessibilityElementsHidden>
          {articleId ? '🍽' : ''}
        </Text>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  frame: {
    backgroundColor: colors.brandSoft,
    alignItems: 'center',
    justifyContent: 'center',
    overflow: 'hidden',
    padding: spacing.xs,
  },
  placeholder: { fontSize: fontSize.xl },
});
